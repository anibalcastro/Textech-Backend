<?php

namespace App\Services;

use App\Models\{Clientes, Empresas, Productos, OrdenPedido, ReparacionPrendas};
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

final class ListadoTextec
{
    public static function consultar(string $tipo, Request $request)
    {
        [$model, $columns, $fields] = match ($tipo) {
            'clientes' => [Clientes::class, ['id','nombre','apellido1','apellido2','cedula','empresa','departamento'], ['nombre','cedula','empresa','departamento']],
            'empresas' => [Empresas::class, ['id','nombre_empresa','email'], ['nombre_empresa','email']],
            'productos' => [Productos::class, ['id','nombre_producto','descripcion','precio_unitario'], ['nombre_producto','descripcion']],
            'ordenes' => [OrdenPedido::class, ['id','titulo','estado','fecha_orden','pizarra','tela'], ['titulo','estado','empresa']],
            'reparaciones' => [ReparacionPrendas::class, ['id','titulo','estado','fecha'], ['titulo','estado','empresa']],
        };
        $order = in_array($tipo, ['ordenes','reparaciones'], true);
        $args = $request->validate([
            'campo'=>['sometimes','string',Rule::in($fields)],
            'q'=>['nullable','string','max:100'],
            'orden'=>['sometimes','string',Rule::in(['nuevo','anterior','az','za'])],
            'page'=>['sometimes','integer','min:1','max:100000'],
            'limite'=>['sometimes','integer',Rule::in([15,30,60])],
        ]);
        $base = (new $model)->getTable();
        $query = $model::query()->select(array_map(fn($column)=>"$base.$column", $columns));
        if ($order) {
            $query->leftJoin('empresas as e','e.id','=',"$base.id_empresa")
                ->addSelect('e.nombre_empresa as empresa')
                ->where("$base.estado",'<>','Anulada');
        }
        $field = $args['campo'] ?? $fields[0];
        $term = trim($args['q'] ?? '');
        if ($term !== '') {
            $pattern = '%'.strtr($term,['!'=>'!!','%'=>'!%','_'=>'!_']).'%';
            $column = $order && $field === 'empresa' ? 'e.nombre_empresa' : "$base.$field";
            if ($tipo === 'clientes' && $field === 'nombre') {
                $column = $query->getConnection()->getDriverName() === 'sqlite'
                    ? "nombre || ' ' || coalesce(apellido1,'') || ' ' || coalesce(apellido2,'')"
                    : "concat_ws(' ',nombre,apellido1,apellido2)";
            }
            $query->whereRaw("($column) LIKE ? ESCAPE '!'", [$pattern]);
        }
        $sort = $args['orden'] ?? 'nuevo';
        if (in_array($sort,['az','za'],true)) {
            $query->orderBy("$base.".$fields[0], $sort === 'az' ? 'asc' : 'desc');
        } elseif ($tipo === 'reparaciones') {
            $query->orderByRaw("case when $base.estado = ? then 0 else 1 end", ['Taller'])
                ->orderBy("$base.fecha", $sort === 'nuevo' ? 'desc' : 'asc');
        }
        $page = $query->orderBy("$base.id", $sort === 'anterior' ? 'asc' : 'desc')
            ->paginate((int)($args['limite'] ?? 30), ['*'], 'page', (int)($args['page'] ?? 1));
        return response()->json([
            'data'=>array_map(fn($row)=>$row->getAttributes(),$page->items()),
            'meta'=>['total'=>$page->total(),'pagina'=>$page->currentPage(),'paginas'=>$page->lastPage()],
        ]);
    }
}
