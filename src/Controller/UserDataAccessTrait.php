<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\MeasurementCategory;
use App\Entity\User;

/**
 * Wspólne sprawdzenia dostępu dla kontrolerów operujących na danych użytkownika (WN-09, WN-10).
 * Wymaga użycia w klasie dziedziczącej po AbstractController.
 */
trait UserDataAccessTrait
{
    private function requireUser(): User
    {
        $this->denyAccessUnlessGranted('ROLE_USER');
        $user = $this->getUser();
        if (!$user instanceof User) {
            throw $this->createAccessDeniedException();
        }

        return $user;
    }

    /**
     * Cudze kategorie (i wszystko, co do nich należy) są dla użytkownika "niewidoczne" - zwracamy 404.
     */
    private function assertCategoryOwner(?MeasurementCategory $category): void
    {
        if ($category === null || $category->getUser() !== $this->requireUser()) {
            throw $this->createNotFoundException();
        }
    }

    private function denyInvalidCsrf(string $id, string $token): void
    {
        if (!$this->isCsrfTokenValid($id, $token)) {
            throw $this->createAccessDeniedException('Nieprawidłowy token CSRF.');
        }
    }
}
