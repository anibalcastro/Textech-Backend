<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Archivos;
use App\Models\OrdenPedido;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class ArchivosController extends Controller
{
    public function store(Request $request)
    {
        $request->validate([
            'file' => 'required|file|mimes:pdf,xls,xlsx,doc,docx,png,jpg,jpeg,heif,hevc|max:2048',
            'order_id' => 'required|integer|exists:orden_pedido,id',
        ]);
        $file = $request->file('file');
        $ext = strtolower($file->getClientOriginalExtension());
        abort_unless(in_array($ext, ['pdf','xls','xlsx','doc','docx','png','jpg','jpeg','heif','hevc'],true),422);
        $stem = pathinfo($file->getClientOriginalName(), PATHINFO_FILENAME);
        $label = substr(Str::slug($stem,'_') ?: 'adjunto',0,100);
        $path = $file->storeAs('', 'tx_'.Str::uuid().'__'.$label.'.'.$ext, 'archivos');
        abort_unless($path,500);
        try {
            Archivos::create(['order_id'=>$request->integer('order_id'),'file_path'=>$path]);
        } catch (\Throwable $e) {
            Storage::disk('archivos')->delete($path);
            throw $e;
        }
        return response()->json(['message'=>'Archivo guardado.'],201);
    }

    public static function etiqueta(string $name): string
    {
        return preg_replace('/^tx_[0-9a-f-]{36}__/i','',basename($name));
    }

    private function ruta(Archivos $archivo): string
    {
        $name = (string)$archivo->file_path;
        abort_if($name==='' || str_starts_with($name,'.') || basename($name)!==$name ||
            str_contains($name,chr(92)) || preg_match('/[[:cntrl:]]/',$name),404);
        $disk = Storage::disk('archivos');
        $root = realpath($disk->path(''));
        $file = $disk->path($name);
        abort_unless($root && is_file($file) && !is_link($file) && dirname(realpath($file))===$root,404);
        return $name;
    }

    public function descargar($orderId, $id)
    {
        $archivo = OrdenPedido::findOrFail($orderId)->archivos()->whereKey($id)->firstOrFail();
        $name = $this->ruta($archivo);
        $label = preg_replace('/[^A-Za-z0-9_.-]/','_',Str::ascii(self::etiqueta($name)));
        return Storage::disk('archivos')->download($name, $label ?: 'adjunto', [
            'Content-Type'=>'application/octet-stream',
            'Cache-Control'=>'private, no-store, max-age=0',
            'X-Content-Type-Options'=>'nosniff',
        ]);
    }

    public function delete($id)
    {
        $archivo = Archivos::findOrFail($id);
        $name = $this->ruta($archivo);
        $shared = Archivos::where('file_path',$name)->where($archivo->getKeyName(),'<>',$archivo->getKey())->exists();
        if (!$shared && !Storage::disk('archivos')->delete($name)) {
            return response()->json(['message'=>'No se pudo eliminar el adjunto.'],500);
        }
        $archivo->delete();
        return response()->json(['message'=>'Registro eliminado.','status'=>200]);
    }
}
