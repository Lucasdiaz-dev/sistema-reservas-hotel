<?php

namespace App\EventSubscriber;

use App\Security\DestinoInterno;
use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Http\Event\LoginSuccessEvent;

class RedireccionLoginAdmin implements EventSubscriberInterface
{
    private UrlGeneratorInterface $generadorDeUrls;
    private DestinoInterno $destinoInterno;

    public function __construct(UrlGeneratorInterface $generadorDeUrls, DestinoInterno $destinoInterno)
    {
        $this->generadorDeUrls = $generadorDeUrls;
        $this->destinoInterno = $destinoInterno;
    }

    public static function getSubscribedEvents(): array
    {
        return [
            LoginSuccessEvent::class => 'alEntrar',
        ];
    }

    /**
     * Mantiene la redirección post-login en una ruta interna.
     * Un admin que entra desde el inicio o desde la reserva igual va a /admin/reservas.
     * Cualquier otra página interna que quería abrir se conserva.
     */
    public function alEntrar(LoginSuccessEvent $event): void
    {
        $response = $event->getResponse();
        if (!$response instanceof RedirectResponse) {
            return;
        }

        $request = $event->getRequest();
        $nombreFirewall = $event->getFirewallName();
        $destino = $this->destinoInterno->normalizar($request, $response->getTargetUrl());
        $esAdmin = \in_array('ROLE_ADMIN', $event->getAuthenticatedToken()->getRoleNames(), true);

        if ($esAdmin && ($destino === null || $this->vieneDeInicioODeReserva($request, $destino))) {
            $event->setResponse(new RedirectResponse($this->generadorDeUrls->generate('admin_reservas')));
            $this->destinoInterno->olvidar($request, $nombreFirewall);

            return;
        }

        if ($destino === null) {
            $event->setResponse(new RedirectResponse($this->generadorDeUrls->generate('app_busqueda')));
            $this->destinoInterno->olvidar($request, $nombreFirewall);

            return;
        }

        $event->setResponse(new RedirectResponse($destino));
        $this->destinoInterno->olvidar($request, $nombreFirewall);
    }

    private function vieneDeInicioODeReserva(Request $request, string $destino): bool
    {
        $normalizada = $this->destinoInterno->normalizar($request, $destino);
        if ($normalizada === null) {
            return true;
        }

        $partes = parse_url($normalizada);
        $ruta = \is_array($partes) ? ($partes['path'] ?? '') : '';

        return $ruta === $this->generadorDeUrls->generate('app_busqueda')
            || $this->destinoInterno->esConfirmacionDeReserva($request, $normalizada);
    }
}
