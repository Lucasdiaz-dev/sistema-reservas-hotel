<?php

namespace App\Controller;

use App\Entity\User;
use App\Form\RegistrationFormType;
use App\Security\DestinoInterno;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;

class RegistrationController extends AbstractController
{
    private const BIENVENIDA_REGISTRO = 'registration_welcome';

    #[Route('/register', name: 'app_registro', methods: ['GET', 'POST'])]
    public function registrar(Request $request, UserPasswordHasherInterface $hasherContrasena, Security $seguridad, EntityManagerInterface $entityManager, DestinoInterno $destinoInterno): Response
    {
        $usuario = new User();
        $formulario = $this->createForm(RegistrationFormType::class, $usuario);
        $formulario->handleRequest($request);
        $rutaDestino = $destinoInterno->rutaConfirmacionReserva($request, $request->query->get('_target_path'));

        if ($formulario->isSubmitted() && $formulario->isValid()) {
            /** @var string $contrasena */
            $contrasena = $formulario->get('plainPassword')->getData();

            $usuario->setPassword($hasherContrasena->hashPassword($usuario, $contrasena));

            $entityManager->persist($usuario);
            $entityManager->flush();

            $seguridad->login($usuario, 'form_login', 'main');

            if ($rutaDestino !== null) {
                $destinoInterno->olvidar($request, 'main');

                return $this->redirect($rutaDestino);
            }

            $request->getSession()->set(self::BIENVENIDA_REGISTRO, true);

            return $this->redirectToRoute('app_bienvenida');
        }

        return $this->render('registro/registro.html.twig', [
            'formularioRegistro' => $formulario,
            'ruta_destino' => $rutaDestino,
        ]);
    }

    #[Route('/bienvenida', name: 'app_bienvenida', methods: ['GET'])]
    public function bienvenida(Request $request): Response
    {
        $usuario = $this->getUser();
        if (!$request->getSession()->get(self::BIENVENIDA_REGISTRO) || !$usuario instanceof User) {
            return $this->redirectToRoute('app_busqueda');
        }

        return $this->render('registro/bienvenida.html.twig', [
            'nombre' => $usuario->getNombre(),
        ]);
    }
}
