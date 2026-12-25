<?php
namespace Tests\Feature;

use Tests\TestCase;
use App\Models\{Archivos,OrdenPedido};
use App\Http\Controllers\Api\V1\{ArchivosController,ReportesController};
use Illuminate\Support\Facades\{Storage,DB,Schema};

final class DocumentosTextecTest extends TestCase
{
    public function test_sin_sesion_no_hay_descargas(): void
    {
        foreach (['files/descarga/1/1','pdf/orden_pedido/1','pdf/reparacion/1','pdf/pagos/orden/1',
                  'pdf/saldos-pendientes','pdf/mejores-productos','reporte-inventario','reporte-clientes',
                  'mediciones-clientes/demo'] as $uri) {
            $this->getJson('/api/v1/'.$uri)->assertUnauthorized();
        }
        $this->postJson('/api/v1/pdf/ventas')->assertUnauthorized();
    }

    public function test_nombre_textec_con_titulo(): void
    {
        $m = new \ReflectionMethod(ReportesController::class,'enviarPdf');
        foreach (['Órdenes de José'=>'Órdenes de José','A/B: C.pdf'=>'A B C','...'=>'Documento','0'=>'0'] as $input=>$label) {
            $r = $m->invoke(app(ReportesController::class),'%PDF-1.4',(string)$input);
            $this->assertStringContainsString("filename*=UTF-8''".rawurlencode('Textec_'.$label.'.pdf'), $r->headers->get('Content-Disposition'));
            $this->assertSame('Content-Disposition',$r->headers->get('Access-Control-Expose-Headers'));
        }
    }

    public function test_almacenamiento_y_pdf(): void
    {
        foreach (['archivos','reportes'] as $disk) {
            $this->assertSame(storage_path("app/private/$disk"),config("filesystems.disks.$disk.root"));
            $this->assertSame('private',config("filesystems.disks.$disk.visibility"));
            $this->assertNull(config("filesystems.disks.$disk.url"));
        }
        $m = new \ReflectionMethod(ReportesController::class,'enviarPdf');
        $r = $m->invoke(app(ReportesController::class),'%PDF-1.4','Orden prueba.pdf');
        $this->assertSame('%PDF-1.4',$r->getContent());
        $this->assertSame('application/pdf',$r->headers->get('Content-Type'));
        $this->assertTrue($r->headers->hasCacheControlDirective('no-store'));
        $this->assertStringStartsWith('attachment;', $r->headers->get('Content-Disposition'));
    }

    public function test_descarga_vinculada_al_pedido(): void
    {
        $this->assertSame('testing',app()->environment());
        $this->assertSame('sqlite',config('database.default'));
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        $orders=(new OrdenPedido)->getTable();
        $files=(new Archivos)->getTable();
        Schema::create($orders,fn($t)=>$t->id());
        Schema::create($files,function($t){$t->id();$t->integer('order_id');$t->string('file_path');});
        DB::table($orders)->insert([['id'=>1],['id'=>2]]);
        DB::table($files)->insert(['id'=>3,'order_id'=>1,'file_path'=>'demo.pdf']);
        Storage::fake('archivos')->put('demo.pdf','%PDF-prueba');
        $ctrl=app(ArchivosController::class);
        $r=$ctrl->descargar(1,3);
        $this->assertTrue($r->headers->hasCacheControlDirective('no-store'));
        ob_start();
        try {$r->sendContent();$bytes=ob_get_contents();} finally {ob_end_clean();}
        $this->assertSame('%PDF-prueba',$bytes);
        $this->expectException(\Illuminate\Database\Eloquent\ModelNotFoundException::class);
        $ctrl->descargar(2,3);
    }
}
