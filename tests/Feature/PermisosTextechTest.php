<?php

namespace Tests\Feature;

use App\Http\Middleware\PermisoTextech;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Tests\TestCase;

final class PermisosTextechTest extends TestCase
{
    public function test_base_temporal(): void
    {
        $this->assertTrue(app()->environment('testing'));
        $this->assertSame('sqlite', config('database.default'));
        $this->assertSame(':memory:', config('database.connections.sqlite.database'));
        $this->assertEmpty(config('database.connections.sqlite.url'));
        $this->assertSame('sqlite', app('db')->connection()->getDriverName());
    }

    public function test_matriz_sin_ejecutar_controladores(): void
    {
        foreach (['Admin','Colaborador','Visor',null,'Otro'] as $rol) {
            foreach ([
                ['ver','GET',3], ['recurso','GET',3], ['editar','POST',2],
                ['editar','GET',2], ['administrar','POST',1], ['administrar','GET',1],
                ['administrar','DELETE',1], ['recurso','DELETE',1], ['ver','POST',0],
                ['editar','HEAD',0], ['desconocido','GET',0],
            ] as [$accion,$metodo,$cantidad]) {
                $req = Request::create('/prueba', $metodo);
                $req->setUserResolver(fn () => (object)['role' => $rol]);
                $permitidos = array_slice(['Admin','Colaborador','Visor'],0,$cantidad);
                $resultado = (new PermisoTextech())->handle($req, fn () => new Response('',204), $accion);
                $this->assertSame(in_array($rol,$permitidos,true) ? 204 : 403, $resultado->getStatusCode(), "$rol $metodo $accion");
            }
        }
    }

    public function test_rutas_con_permisos(): void
    {
        $n = 0;
        foreach (app('router')->getRoutes() as $ruta) {
            $uri = $ruta->uri();
            if (!str_starts_with($uri,'api/v1/') && !in_array($uri,['api/user','mostrar-inventario'],true)) continue;
            $capas = $ruta->gatherMiddleware();
            if ($uri === 'api/v1/login') {
                $this->assertNotContains('jwt.auth',$capas);
                continue;
            }
            $this->assertContains($uri === 'api/user' ? 'auth:sanctum' : 'jwt.auth', $capas, $uri);
            $reglas = array_filter($capas,fn($m) => is_string($m) && str_starts_with($m, PermisoTextech::class.':'));
            $this->assertCount(1,$reglas,$uri);
            $accion = explode(':',reset($reglas))[1];
            if (in_array('DELETE',$ruta->methods()) || preg_match('~/(eliminar|anular)/?~',$uri)) {
                $this->assertFalse(PermisoTextech::permite('Colaborador',$accion,$ruta->methods()[0]),$uri);
            }
            if (in_array($uri, ['api/v1/orden/pizarra/{id_orden}','api/v1/orden/tela/{id_orden}','api/v1/personas/modificar/estado/{id}'],true)) {
                $this->assertSame('editar',$accion);
            }
            ++$n;
        }
        $this->assertGreaterThanOrEqual(100,$n);
    }

    public function test_inventario_sin_token(): void
    {
        $this->getJson('/mostrar-inventario')->assertUnauthorized();
    }

    public function test_ordenes_sin_token(): void
    {
        $this->getJson('/api/v1/ordenes')->assertUnauthorized();
    }
}
