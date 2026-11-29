<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\ExceptionEvent;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\KernelEvents;

/**
 * Atrapa cualquier excepción no manejada y muestra una página de error
 * amigable en español en lugar de la página 500 por defecto de Symfony.
 */
class ManejoExcepcionesSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // Prioridad -64: corre después del firewall de seguridad (que redirige
        // al login) y antes del ErrorListener de Symfony (-128).
        return [
            KernelEvents::EXCEPTION => ['alManejarExcepcion', -64],
        ];
    }

    public function alManejarExcepcion(ExceptionEvent $evento): void
    {
        $excepcion = $evento->getThrowable();

        $codigo = $excepcion instanceof HttpExceptionInterface
            ? $excepcion->getStatusCode()
            : Response::HTTP_INTERNAL_SERVER_ERROR;

        $mensaje = match ($codigo) {
            Response::HTTP_NOT_FOUND => 'La página que buscás no existe.',
            Response::HTTP_FORBIDDEN => 'No tenés permiso para acceder a esta sección.',
            default => 'Ocurrió un error inesperado. Por favor, intentá nuevamente más tarde.',
        };

        $html = sprintf(
            '<!DOCTYPE html><html lang="es"><head><meta charset="UTF-8"><title>Error</title>'
            . '<style>body{font-family:sans-serif;text-align:center;padding:60px;color:#333}'
            . 'a{color:#0d6efd}</style></head><body>'
            . '<h1>Ups, algo salió mal</h1><p>%s</p><p><a href="/">Volver al inicio</a></p>'
            . '</body></html>',
            htmlspecialchars($mensaje, \ENT_QUOTES, 'UTF-8')
        );

        $evento->setResponse(new Response($html, $codigo));
    }
}
