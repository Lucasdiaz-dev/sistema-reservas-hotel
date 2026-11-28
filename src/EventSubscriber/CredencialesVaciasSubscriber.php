<?php

namespace App\EventSubscriber;

use Symfony\Component\EventDispatcher\EventSubscriberInterface;
use Symfony\Component\Security\Core\Exception\CustomUserMessageAuthenticationException;
use Symfony\Component\Security\Http\Authenticator\Passport\Badge\UserBadge;
use Symfony\Component\Security\Http\Authenticator\Passport\Credentials\PasswordCredentials;
use Symfony\Component\Security\Http\Event\CheckPassportEvent;

/**
 * Rechaza un login con campos vacíos antes de buscar el usuario,
 * para que el mensaje hable del formulario y no de una cuenta inexistente.
 */
class CredencialesVaciasSubscriber implements EventSubscriberInterface
{
    public static function getSubscribedEvents(): array
    {
        // Después del control CSRF (512) y antes de buscar el usuario (256).
        return [CheckPassportEvent::class => ['rechazarCredencialesVacias', 384]];
    }

    public function rechazarCredencialesVacias(CheckPassportEvent $event): void
    {
        $passport = $event->getPassport();
        if (!$passport->hasBadge(UserBadge::class) || !$passport->hasBadge(PasswordCredentials::class)) {
            return;
        }

        /** @var UserBadge $credencialUsuario */
        $credencialUsuario = $passport->getBadge(UserBadge::class);
        /** @var PasswordCredentials $credencialContrasena */
        $credencialContrasena = $passport->getBadge(PasswordCredentials::class);

        $faltaEmail = '' === trim($credencialUsuario->getUserIdentifier());
        $faltaContrasena = '' === $credencialContrasena->getPassword();

        if ($faltaEmail && $faltaContrasena) {
            throw new CustomUserMessageAuthenticationException('Please enter your email and your password.');
        }

        if ($faltaEmail) {
            throw new CustomUserMessageAuthenticationException('Please enter your email.');
        }

        if ($faltaContrasena) {
            throw new CustomUserMessageAuthenticationException('Please enter your password.');
        }
    }
}
