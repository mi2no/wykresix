<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Goal;
use App\Entity\MeasurementCategory;
use App\Util\InputParser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Strona celu kategorii: podgląd celu albo formularz jego dodania (WF-20). Kategoria może mieć co najwyżej jeden cel.
 */
final class GoalController extends AbstractController
{
    use UserDataAccessTrait;

    public const DIRECTIONS = [
        'increase' => 'Wzrost - cel osiągnięty, gdy wartość jest większa lub równa docelowej',
        'decrease' => 'Spadek - cel osiągnięty, gdy wartość jest mniejsza lub równa docelowej',
    ];

    #[Route('/categories/{id}/goal', name: 'app_goal_index', requirements: ['id' => '\d+'], methods: ['GET', 'POST'])]
    public function index(MeasurementCategory $category, Request $request, ValidatorInterface $validator, EntityManagerInterface $entityManager): Response
    {
        $this->assertCategoryOwner($category);

        if ($category->getGoal() !== null) {
            if ($request->isMethod('POST')) {
                $this->addFlash('error', 'Ta kategoria ma już przypisany cel.');

                return $this->redirectToRoute('app_goal_index', ['id' => $category->getId()]);
            }

            return $this->render('goal/index.html.twig', [
                'category' => $category,
                'goal' => $category->getGoal(),
            ]);
        }

        $data = ['target_value' => '', 'target_date' => '', 'direction' => 'increase'];
        $errors = [];

        if ($request->isMethod('POST')) {
            $this->denyInvalidCsrf('goal_create_'.$category->getId(), (string) $request->request->get('_token'));

            $data = [
                'target_value' => InputParser::normalizeNumber((string) $request->request->get('target_value')),
                'target_date' => trim((string) $request->request->get('target_date')),
                'direction' => (string) $request->request->get('direction'),
            ];

            foreach ($validator->validate($data['target_value'], [
                new Assert\NotBlank(message: 'Podaj wartość docelową.'),
                new Assert\Regex(
                    pattern: InputParser::DECIMAL_PATTERN,
                    message: 'Wartość docelowa musi być liczbą (maks. 11 cyfr przed i 4 cyfry po przecinku).',
                ),
            ]) as $violation) {
                $errors['target_value'][] = (string) $violation->getMessage();
            }

            foreach ($validator->validate($data['direction'], [
                new Assert\Choice(choices: array_keys(self::DIRECTIONS), message: 'Wybierz kierunek celu.'),
            ]) as $violation) {
                $errors['direction'][] = (string) $violation->getMessage();
            }

            $targetDate = InputParser::parseDate($data['target_date'], ['Y-m-d']);
            if ($data['target_date'] !== '' && $targetDate === null) {
                $errors['target_date'][] = 'Podaj prawidłową datę osiągnięcia celu (lata 1900-2100).';
            }

            if ($errors === []) {
                $goal = (new Goal())
                    ->setTargetValue($data['target_value'])
                    ->setTargetDate($targetDate)
                    ->setDirection($data['direction']);
                $category->setGoal($goal);

                $entityManager->persist($goal);
                $entityManager->flush();
                $this->addFlash('success', 'Cel został dodany.');

                return $this->redirectToRoute('app_goal_index', ['id' => $category->getId()]);
            }
        }

        return $this->render('goal/index.html.twig', [
            'category' => $category,
            'goal' => null,
            'data' => $data,
            'errors' => $errors,
            'directions' => self::DIRECTIONS,
        ], new Response(status: $errors === [] ? Response::HTTP_OK : Response::HTTP_UNPROCESSABLE_ENTITY));
    }
}
