<?php

namespace App\Security;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Exception\MethodNotAllowedException;
use Symfony\Component\Routing\Exception\ResourceNotFoundException;
use Symfony\Component\Routing\RouterInterface;

/**
 * Convierte la URL de vuelta del login o del registro en una ruta interna de la app.
 * Descarta hosts externos, URLs con protocolo relativo y lo que el enrutador no reconoce.
 */
class DestinoInterno
{
    private const LONGITUD_MAXIMA_CONSULTA = 2000;

    private RouterInterface $router;

    public function __construct(RouterInterface $router)
    {
        $this->router = $router;
    }

    public function normalizar(Request $request, mixed $valor): ?string
    {
        $ruta = $this->buscarRuta($request, $valor);
        if ($ruta === null) {
            return null;
        }

        return $ruta['url'];
    }

    public function esConfirmacionDeReserva(Request $request, ?string $url): bool
    {
        $ruta = $this->buscarRuta($request, $url);

        return $ruta !== null && $ruta['nombre'] === 'app_reserva_confirmar';
    }

    /**
     * URL relativa de confirmar reserva, o null si el valor no es ese flujo.
     */
    public function rutaConfirmacionReserva(Request $request, mixed $valor): ?string
    {
        $ruta = $this->buscarRuta($request, $valor);
        if ($ruta === null || $ruta['nombre'] !== 'app_reserva_confirmar') {
            return null;
        }

        return $ruta['url'];
    }

    public function guardado(Request $request, string $nombreFirewall): mixed
    {
        if (!$request->hasSession()) {
            return null;
        }

        return $request->getSession()->get($this->claveSesion($nombreFirewall));
    }

    public function recordar(Request $request, string $nombreFirewall, string $url): void
    {
        if (!$request->hasSession()) {
            return;
        }

        $request->getSession()->set($this->claveSesion($nombreFirewall), $url);
    }

    public function olvidar(Request $request, string $nombreFirewall): void
    {
        if (!$request->hasSession()) {
            return;
        }

        $request->getSession()->remove($this->claveSesion($nombreFirewall));
    }

    /**
     * @return array{nombre: string, url: string}|null
     */
    private function buscarRuta(Request $request, mixed $valor): ?array
    {
        if (!\is_string($valor) || $valor === '' || \strlen($valor) > 2048) {
            return null;
        }

        if (preg_match('/[\x00-\x1F\x7F\\\\]/', $valor) === 1 || str_contains($valor, '@')) {
            return null;
        }

        $esRelativa = str_starts_with($valor, '/') && !str_starts_with($valor, '//');
        $minusculas = strtolower($valor);
        $esHttp = str_starts_with($minusculas, 'http://') || str_starts_with($minusculas, 'https://');
        if (!$esRelativa && !$esHttp) {
            return null;
        }

        $partes = parse_url($valor);
        if ($partes === false || isset($partes['user']) || isset($partes['pass'])) {
            return null;
        }

        if (!$this->mismoOrigen($request, $partes)) {
            return null;
        }

        $camino = $partes['path'] ?? '';
        $rutaDecodificada = rawurldecode($camino);
        if (
            $rutaDecodificada === ''
            || !str_starts_with($rutaDecodificada, '/')
            || str_starts_with($rutaDecodificada, '//')
            || str_contains($rutaDecodificada, '//')
            || str_contains($rutaDecodificada, '\\')
            || str_contains($rutaDecodificada, "\0")
        ) {
            return null;
        }

        $consulta = $this->parametrosConsulta($partes['query'] ?? null);
        if ($consulta === null) {
            return null;
        }

        $coincidencia = $this->coincidirRuta($rutaDecodificada);
        if ($coincidencia === null) {
            return null;
        }

        $nombre = $coincidencia['_route'] ?? null;
        if (!\is_string($nombre) || $nombre === '' || str_starts_with($nombre, '_')) {
            return null;
        }

        $parametrosRuta = [];
        foreach ($coincidencia as $clave => $parametro) {
            if (!\is_string($clave) || str_starts_with($clave, '_')) {
                continue;
            }
            if (!\is_scalar($parametro)) {
                return null;
            }
            $parametrosRuta[$clave] = $parametro;
            unset($consulta[$clave]);
        }

        $url = $this->router->generate($nombre, $parametrosRuta);
        if ($consulta !== []) {
            $url .= (str_contains($url, '?') ? '&' : '?').http_build_query($consulta, '', '&');
        }

        return ['nombre' => $nombre, 'url' => $url];
    }

    /**
     * @param array<string, mixed> $partes
     */
    private function mismoOrigen(Request $request, array $partes): bool
    {
        if (!isset($partes['host'])) {
            return !isset($partes['scheme']);
        }

        $esquema = strtolower((string) ($partes['scheme'] ?? ''));
        if (!\in_array($esquema, ['http', 'https'], true) || $esquema !== $request->getScheme()) {
            return false;
        }

        if (strtolower((string) $partes['host']) !== strtolower($request->getHost())) {
            return false;
        }

        $puerto = $partes['port'] ?? ($esquema === 'https' ? 443 : 80);

        return (int) $puerto === $request->getPort();
    }

    /**
     * @return array<string, string>|null
     */
    private function parametrosConsulta(mixed $consulta): ?array
    {
        if ($consulta === null || $consulta === '') {
            return [];
        }

        if (!\is_string($consulta) || \strlen($consulta) > self::LONGITUD_MAXIMA_CONSULTA) {
            return null;
        }

        $analizados = [];
        parse_str($consulta, $analizados);
        $seguros = [];
        foreach ($analizados as $clave => $parametro) {
            if (!\is_string($clave) || !\is_scalar($parametro)) {
                continue;
            }
            $seguros[$clave] = (string) $parametro;
        }

        return $seguros;
    }

    /**
     * @return array<string, mixed>|null
     */
    private function coincidirRuta(string $ruta): ?array
    {
        $contexto = $this->router->getContext();
        $metodo = $contexto->getMethod();
        $contexto->setMethod('GET');

        try {
            return $this->router->match($ruta);
        } catch (ResourceNotFoundException|MethodNotAllowedException) {
            return null;
        } finally {
            $contexto->setMethod($metodo);
        }
    }

    private function claveSesion(string $nombreFirewall): string
    {
        return '_security.'.$nombreFirewall.'.target_path';
    }
}
