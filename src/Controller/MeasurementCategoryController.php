<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MeasurementCategory;
use App\Entity\User;
use App\Repository\MeasurementCategoryRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

#[Route('/categories')]
final class MeasurementCategoryController extends AbstractController
{
    #[Route('', name: 'app_measurement_category_index', methods: ['GET'])]
    public function index(MeasurementCategoryRepository $repository): Response
    {
        $user = $this->requireUser();

        return $this->render('measurement_category/index.html.twig', [
            'categories' => $repository->findBy(['user' => $user], ['createdAt' => 'DESC']),
            'createErrors' => [],
            'createData' => ['name' => '', 'unit' => '', 'description' => ''],
        ]);
    }

    #[Route('/new', name: 'app_measurement_category_create', methods: ['POST'])]
    public function create(Request $request, ValidatorInterface $validator, EntityManagerInterface $entityManager, MeasurementCategoryRepository $repository): Response
    {
        $user = $this->requireUser();
        $this->denyInvalidCsrf('category_create', (string) $request->request->get('_token'));
        $data = $this->categoryData($request);
        $errors = $this->validateData($data, $validator);

        if ($errors !== []) {
            return $this->render('measurement_category/index.html.twig', [
                'categories' => $repository->findBy(['user' => $user], ['createdAt' => 'DESC']),
                'createErrors' => $errors,
                'createData' => $data,
            ], new Response(status: Response::HTTP_UNPROCESSABLE_ENTITY));
        }

        $category = (new MeasurementCategory())
            ->setName($data['name'])
            ->setUnit($data['unit'] !== '' ? $data['unit'] : null)
            ->setDescription($data['description'] !== '' ? $data['description'] : null)
            ->setCreatedAt(new \DateTimeImmutable())
            ->setUser($user);

        $entityManager->persist($category);
        $entityManager->flush();
        $this->addFlash('success', 'Kategoria została dodana.');

        return $this->redirectToRoute('app_measurement_category_index');
    }

    #[Route('/{id}/edit', name: 'app_measurement_category_update', methods: ['POST'])]
    public function update(MeasurementCategory $category, Request $request, ValidatorInterface $validator, EntityManagerInterface $entityManager): Response
    {
        $this->assertOwner($category);
        $this->denyInvalidCsrf('category_edit_'.$category->getId(), (string) $request->request->get('_token'));
        $data = $this->categoryData($request);
        $errors = $this->validateData($data, $validator);

        if ($errors !== []) {
            foreach ($errors as $error) {
                $this->addFlash('error', $error);
            }
            return $this->redirectToRoute('app_measurement_category_index', ['edit' => $category->getId()]);
        }

        $category->setName($data['name'])
            ->setUnit($data['unit'] !== '' ? $data['unit'] : null)
            ->setDescription($data['description'] !== '' ? $data['description'] : null);
        $entityManager->flush();
        $this->addFlash('success', 'Kategoria została zaktualizowana.');

        return $this->redirectToRoute('app_measurement_category_index');
    }

    #[Route('/{id}/delete', name: 'app_measurement_category_delete', methods: ['POST'])]
    public function delete(MeasurementCategory $category, Request $request, EntityManagerInterface $entityManager): Response
    {
        $this->assertOwner($category);
        $this->denyInvalidCsrf('category_delete_'.$category->getId(), (string) $request->request->get('_token'));
        $entityManager->remove($category);
        $entityManager->flush();
        $this->addFlash('success', 'Kategoria i powiązane z nią dane zostały usunięte.');

        return $this->redirectToRoute('app_measurement_category_index');
    }

    private function requireUser(): User
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }
        return $user;
    }

    private function assertOwner(MeasurementCategory $category): void
    {
        if ($category->getUser() !== $this->requireUser()) {
            throw $this->createNotFoundException();
        }
    }

    private function denyInvalidCsrf(string $id, string $token): void
    {
        if (!$this->isCsrfTokenValid($id, $token)) {
            throw $this->createAccessDeniedException('Nieprawidłowy token CSRF.');
        }
    }

    private function categoryData(Request $request): array
    {
        return [
            'name' => trim((string) $request->request->get('name')),
            'unit' => trim((string) $request->request->get('unit')),
            'description' => trim((string) $request->request->get('description')),
        ];
    }

    private function validateData(array $data, ValidatorInterface $validator): array
    {
        $constraints = new Assert\Collection([
            'name' => [new Assert\NotBlank(message: 'Nazwa kategorii jest wymagana.'), new Assert\Length(max: 255, maxMessage: 'Nazwa może mieć maksymalnie 255 znaków.')],
            'unit' => [new Assert\Length(max: 50, maxMessage: 'Jednostka może mieć maksymalnie 50 znaków.')],
            'description' => [new Assert\Length(max: 1000, maxMessage: 'Opis może mieć maksymalnie 1000 znaków.')],
        ]);
        return array_map(static fn ($violation) => $violation->getMessage(), iterator_to_array($validator->validate($data, $constraints)));
    }
}
