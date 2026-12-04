<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\User;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\PasswordHasher\Hasher\UserPasswordHasherInterface;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Bundle\SecurityBundle\Security;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

final class RegistrationController extends AbstractController
{
    #[Route('/register', name: 'app_register', methods: ['GET', 'POST'])]
    public function register(
        Request $request,
        UserRepository $userRepository,
        UserPasswordHasherInterface $passwordHasher,
        ValidatorInterface $validator,
        EntityManagerInterface $entityManager,
        Security $security,
    ): Response {
        if ($this->getUser() !== null) {
            return $this->redirectToRoute('app_measurement_category_index');
        }

        $email = '';
        $errors = [];

        if ($request->isMethod('POST')) {
            $email = strtolower(trim((string) $request->request->get('email')));
            $password = (string) $request->request->get('password');
            $passwordConfirmation = (string) $request->request->get('password_confirmation');
            $csrfToken = (string) $request->request->get('_token');

            if (!$this->isCsrfTokenValid('register', $csrfToken)) {
                $errors['form'][] = 'Formularz wygasł. Odśwież stronę i spróbuj ponownie.';
            }

            $emailViolations = $validator->validate($email, [
                new Assert\NotBlank(message: 'Podaj adres e-mail.'),
                new Assert\Email(message: 'Podaj prawidłowy adres e-mail.'),
                new Assert\Length(max: 180, maxMessage: 'Adres e-mail może mieć maksymalnie 180 znaków.'),
            ]);

            foreach ($emailViolations as $violation) {
                $errors['email'][] = $violation->getMessage();
            }

            $passwordViolations = $validator->validate($password, [
                new Assert\NotBlank(message: 'Podaj hasło.'),
                new Assert\Length(
                    min: 8,
                    max: 4096,
                    minMessage: 'Hasło musi mieć co najmniej 8 znaków.',
                    maxMessage: 'Hasło jest zbyt długie.',
                ),
            ]);

            foreach ($passwordViolations as $violation) {
                $errors['password'][] = $violation->getMessage();
            }

            if ($password !== $passwordConfirmation) {
                $errors['password_confirmation'][] = 'Podane hasła nie są takie same.';
            }

            if ($email !== '' && $userRepository->findOneBy(['email' => $email]) !== null) {
                $errors['email'][] = 'Konto z tym adresem e-mail już istnieje.';
            }

            if ($errors === []) {
                $user = (new User())
                    ->setEmail($email)
                    ->setPassword('');

                $user->setPassword($passwordHasher->hashPassword($user, $password));
                $entityManager->persist($user);
                $entityManager->flush();

                $security->login($user, 'form_login');
                $this->addFlash('success', 'Konto zostało utworzone. Jesteś zalogowany.');

                return $this->redirectToRoute('app_measurement_category_index');
            }
        }

        return $this->render('registration/register.html.twig', [
            'email' => $email,
            'errors' => $errors,
        ]);
    }
}
