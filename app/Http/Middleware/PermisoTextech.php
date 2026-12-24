<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

final class PermisoTextech
{
    public static function permite(?string $rol, string $accion, string $metodo): bool
    {
        // apiResource registra también destroy en clientes y mediciones.
        if ($accion === 'recurso') {
            $accion = match ($metodo) {
                'GET', 'HEAD' => 'ver',
                'DELETE' => 'administrar',
                default => '',
            };
        }

        return match ($accion) {
            'ver' => in_array($metodo, ['GET', 'HEAD'], true)
                && in_array($rol, ['Admin', 'Colaborador', 'Visor'], true),
            'editar' => in_array($metodo, ['GET', 'POST', 'PUT', 'PATCH'], true)
                && in_array($rol, ['Admin', 'Colaborador'], true),
            'administrar' => $rol === 'Admin' && $metodo !== 'HEAD',
            default => false,
        };
    }

    public function handle(Request $request, Closure $next, string $accion): Response
    {
        $usuario = $request->user();
        if (!$usuario) {
            return response()->json(['message' => 'Autenticación requerida.'], 401);
        }
        if (!self::permite($usuario->role, $accion, $request->method())) {
            return response()->json(['message' => 'Acceso denegado.'], 403);
        }

        return $next($request);
    }
}
