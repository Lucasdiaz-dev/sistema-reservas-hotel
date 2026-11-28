<?php

namespace App\Controller;

use App\Security\DestinoInterno;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Security\Http\Authentication\AuthenticationUtils;

class SecurityController extends AbstractController
{
    private const FIREWALL = 'main';

    #[Route(path: '/login', name: 'app_login')]
    public function login(AuthenticationUtils $authenticationUtils, Request $request, DestinoInterno $destinoInterno): Response
    {
        $error = $authenticationUtils->getLastAuthenticationError();
        $ultimoEmail = $authenticationUtils->getLastUsername();
        $rutaDestino = $this->rutaDestino($request, $destinoInterno);

        return $this->render('security/login.html.twig', [
            'ultimo_email' => $ultimoEmail,
            'error' => $error,
            'ruta_destino' => $rutaDestino,
            'continuar_reserva' => $destinoInterno->esConfirmacionDeReserva($request, $rutaDestino),
        ]);
    }

    /**
     * Conserva una URL interna de vuelta si el intento falla. Descarta lo que sea externo.
     */
    private function rutaDestino(Request $request, DestinoInterno $destinoInterno): ?string
    {
        $destinoConsulta = $request->query->get('_target_path');
        if (\is_string($destinoConsulta) && $destinoConsulta !== '') {
            $rutaDestino = $destinoInterno->normalizar($request, $destinoConsulta);
            if ($rutaDestino !== null) {
                $destinoInterno->recordar($request, self::FIREWALL, $rutaDestino);
            }

            return $rutaDestino;
        }

        $guardado = $destinoInterno->guardado($request, self::FIREWALL);
        $rutaDestino = $destinoInterno->normalizar($request, $guardado);
        if ($rutaDestino !== null) {
            $destinoInterno->recordar($request, self::FIREWALL, $rutaDestino);
        } elseif (\is_string($guardado) && $guardado !== '') {
            $destinoInterno->olvidar($request, self::FIREWALL);
        }

        return $rutaDestino;
    }

    #[Route(path: '/logout', name: 'app_logout')]
    public function logout(): void
    {
        throw new \LogicException('This method can be blank - it will be intercepted by the logout key on your firewall.');
    }
}
