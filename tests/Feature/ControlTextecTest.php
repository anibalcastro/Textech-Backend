<?php

namespace Tests\Feature;

use Tests\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use App\Services\ListadoTextec;
use App\Http\Middleware\PermisoTextech;

final class ControlTextecTest extends TestCase
{
    public function test_permisos_de_las_rutas_reales(): void
    {
        $count = 0;
        foreach (app('router')->getRoutes() as $route) {
            $uri = $route->uri();
            if (!str_starts_with($uri,'api/v1/') && $uri!=='mostrar-inventario') continue;
            if ($uri==='api/v1/login') continue;
            $layers = $route->gatherMiddleware();
            $this->assertContains('jwt.auth',$layers,$uri);
            $rules = array_values(array_filter($layers, fn($x)=>is_string($x) && str_starts_with($x,PermisoTextech::class.':')));
            $this->assertCount(1,$rules,$uri);
            $action = explode(':',$rules[0])[1];
            foreach (array_diff($route->methods(),['HEAD']) as $method) {
                $delete = $method==='DELETE' || preg_match('~/(anular|eliminar)(/|$)~',$uri);
                $read = $method==='GET' && !$delete && !preg_match('~/(modificar|pizarra|tela|descarga|pdf|reporte-inventario|reporte-clientes|mediciones-clientes)(/|$)~',$uri);
                if (str_contains($uri,'/vista/')) $read = true;
                foreach (['Admin','Colaborador','Visor',null,'Otro'] as $role) {
                    $req = Request::create('/prueba',$method);
                    $req->setUserResolver(fn()=>(object)['role'=>$role]);
                    $result = (new PermisoTextech)->handle($req,fn()=>response('',204),$action);
                    $ok = $role==='Admin' || ($role==='Colaborador' && !$delete) || ($role==='Visor' && $read);
                    $this->assertSame($ok?204:403,$result->getStatusCode(),"$role $uri $method");
                }
                ++$count;
            }
        }
        $this->assertGreaterThanOrEqual(100,$count);
    }

    public function test_listados_en_memoria(): void
    {
        $this->assertSame('testing',app()->environment());
        $this->assertSame('sqlite',config('database.default'));
        $this->assertSame(':memory:',DB::connection()->getDatabaseName());
        foreach ([
            \App\Models\Clientes::class=>['nombre','apellido1','apellido2','cedula','empresa','departamento'],
            \App\Models\Empresas::class=>['nombre_empresa','email'],
            \App\Models\Productos::class=>['nombre_producto','descripcion','precio_unitario'],
            \App\Models\OrdenPedido::class=>['titulo','id_empresa','estado','fecha_orden','pizarra','tela'],
            \App\Models\ReparacionPrendas::class=>['titulo','id_empresa','estado','fecha'],
        ] as $class=>$cols) {
            $table=(new $class)->getTable();
            Schema::create($table,function($t) use ($cols){$t->id();foreach($cols as $c)$t->string($c)->nullable();});
            for($n=1;$n<=17;$n++){
                $row=[$cols[0]=>'Prueba '.$n];
                if(in_array('estado',$cols))$row+=['estado'=>$n===1?'Anulada':'Taller','id_empresa'=>1];
                if($cols[0]==='nombre')$row+=['apellido1'=>'Demo','empresa'=>$n===1?'100%':'100'];
                DB::table($table)->insert($row);
            }
        }
        $get=fn($type,$args)=>ListadoTextec::consultar($type,Request::create('/','GET',$args))->getData(true);
        foreach(['clientes','empresas','productos','ordenes','reparaciones'] as $type){
            $page=$get($type,['limite'=>15,'page'=>2]);
            $this->assertCount(in_array($type,['ordenes','reparaciones'])?1:2,$page['data']);
        }
        $this->assertSame(1,$get('clientes',['campo'=>'empresa','q'=>'%'])['meta']['total']);
        $this->assertSame(1,$get('clientes',['q'=>'17 Demo'])['meta']['total']);
        $this->assertSame(1,$get('clientes',['orden'=>'anterior'])['data'][0]['id']);
        $this->expectException(\Illuminate\Validation\ValidationException::class);
        $get('clientes',['campo'=>'inexistente']);
    }
}
