<?php

declare(strict_types=1);

namespace App\Controller;

use App\Entity\Measurement;
use App\Entity\MeasurementCategory;
use App\Repository\MeasurementRepository;
use App\Util\InputParser;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Controller\AbstractController;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\Routing\Attribute\Route;
use Symfony\Component\Validator\Constraints as Assert;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Widok kategorii z listą pomiarów (WF-10, WF-15) oraz operacje CRUD na pomiarach (WF-11 - WF-14).
 */
final class MeasurementController extends AbstractController
{
    use UserDataAccessTrait;

    private const DATETIME_FORMATS = ['Y-m-d\TH:i', 'Y-m-d\TH:i:s', 'Y-m-d H:i', 'Y-m-d'];
    private const DATETIME_INPUT_FORMAT = 'Y-m-d\TH:i';

    public function __construct(
        private readonly MeasurementRepository $measurementRepository,
        private readonly ValidatorInterface $validator,
        private readonly EntityManagerInterface $entityManager,
    ) {
    }

    #[Route('/categories/{id}', name: 'app_measurement_index', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function index(MeasurementCategory $category, Request $request): Response
    {
        $this->assertCategoryOwner($category);

        return $this->renderCategoryPage($category, $request);
    }

    /**
     * Wykres pomiarów kategorii w czasie, z opcjonalnym zawężeniem do przedziału dat i linią celu.
     */
    #[Route('/categories/{id}/chart', name: 'app_measurement_chart', requirements: ['id' => '\d+'], methods: ['GET'])]
    public function chart(MeasurementCategory $category, Request $request): Response
    {
        $this->assertCategoryOwner($category);

        [$filters, $filterErrors, $from, $to] = $this->filters($request);
        $isFiltered = $filterErrors === [] && ($from !== null || $to !== null);
        $measurements = $this->measurementRepository->findForCategory(
            $category,
            $isFiltered ? $from : null,
            $isFiltered ? $to : null,
            'ASC',
        );

        $points = array_map(static fn (Measurement $m): array => [
            't' => $m->getMeasuredAt()->format('Y-m-d\TH:i:s'),
            'v' => (float) $m->getValue(),
        ], $measurements);

        $goal = $category->getGoal();

        return $this->render('measurement/chart.html.twig', [
            'category' => $category,
            'points' => $points,
            'goal' => $goal,
            'goalValue' => $goal !== null ? (float) $goal->getTargetValue() : null,
            'filters' => $filters,
            'filterQuery' => $this->filterQuery($request),
            'filterErrors' => $filterErrors,
            'isFiltered' => $isFiltered,
        ]);
    }

    #[Route('/categories/{id}/measurements/new', name: 'app_measurement_create', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function create(MeasurementCategory $category, Request $request): Response
    {
        $this->assertCategoryOwner($category);
        $this->denyInvalidCsrf('measurement_create_'.$category->getId(), (string) $request->request->get('_token'));

        $data = $this->measurementData($request);
        [$errors, $measuredAt] = $this->validateMeasurement($data);

        if ($errors !== []) {
            return $this->renderCategoryPage($category, $request, [
                'createErrors' => $errors,
                'createData' => $data,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        // Relację ustawiamy po stronie właściciela - bez ładowania całej kolekcji pomiarów kategorii.
        $measurement = (new Measurement())
            ->setMeasuredAt($measuredAt)
            ->setValue($data['value'])
            ->setCategory($category);

        $this->entityManager->persist($measurement);
        $this->entityManager->flush();
        $this->addFlash('success', 'Pomiar został dodany.');

        return $this->redirectToCategory($category, $request);
    }

    #[Route('/measurements/{id}/edit', name: 'app_measurement_update', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function update(Measurement $measurement, Request $request): Response
    {
        $category = $measurement->getCategory();
        $this->assertCategoryOwner($category);
        $this->denyInvalidCsrf('measurement_edit_'.$measurement->getId(), (string) $request->request->get('_token'));

        $data = $this->measurementData($request);
        [$errors, $measuredAt] = $this->validateMeasurement($data);

        if ($errors !== []) {
            return $this->renderCategoryPage($category, $request, [
                'editId' => $measurement->getId(),
                'editErrors' => $errors,
                'editData' => $data,
            ], Response::HTTP_UNPROCESSABLE_ENTITY);
        }

        $measurement->setMeasuredAt($measuredAt)->setValue($data['value']);
        $this->entityManager->flush();
        $this->addFlash('success', 'Pomiar został zaktualizowany.');

        return $this->redirectToCategory($category, $request);
    }

    #[Route('/measurements/{id}/delete', name: 'app_measurement_delete', requirements: ['id' => '\d+'], methods: ['POST'])]
    public function delete(Measurement $measurement, Request $request): Response
    {
        $category = $measurement->getCategory();
        $this->assertCategoryOwner($category);
        $this->denyInvalidCsrf('measurement_delete_'.$measurement->getId(), (string) $request->request->get('_token'));

        $this->entityManager->remove($measurement);
        $this->entityManager->flush();
        $this->addFlash('success', 'Pomiar został usunięty.');

        return $this->redirectToCategory($category, $request);
    }

    /**
     * @param array<string, mixed> $overrides
     */
    private function renderCategoryPage(MeasurementCategory $category, Request $request, array $overrides = [], int $status = Response::HTTP_OK): Response
    {
        [$filters, $filterErrors, $from, $to] = $this->filters($request);

        // Przy błędnym filtrze pokazujemy wszystkie pomiary (z komunikatami błędów przy polach filtra).
        $isFiltered = $filterErrors === [] && ($from !== null || $to !== null);
        $measurements = $this->measurementRepository->findForCategory(
            $category,
            $isFiltered ? $from : null,
            $isFiltered ? $to : null,
            $filters['sort'] === 'asc' ? 'ASC' : 'DESC',
        );

        return $this->render('measurement/index.html.twig', array_merge([
            'category' => $category,
            'measurements' => $measurements,
            'filters' => $filters,
            'filterQuery' => $this->filterQuery($request),
            'filterErrors' => $filterErrors,
            'isFiltered' => $isFiltered,
            'createErrors' => [],
            'createData' => ['measured_at' => (new \DateTimeImmutable())->format(self::DATETIME_INPUT_FORMAT), 'value' => ''],
            'editId' => null,
            'editErrors' => [],
            'editData' => [],
        ], $overrides), new Response(status: $status));
    }

    /**
     * Odczytuje parametry sortowania i filtrowania z adresu (?sort=asc|desc&from=YYYY-MM-DD&to=YYYY-MM-DD).
     *
     * @return array{0: array{sort: string, from: string, to: string}, 1: array<string, list<string>>, 2: ?\DateTimeImmutable, 3: ?\DateTimeImmutable}
     */
    private function filters(Request $request): array
    {
        $sort = $request->query->getString('sort') === 'asc' ? 'asc' : 'desc';
        $fromRaw = trim($request->query->getString('from'));
        $toRaw = trim($request->query->getString('to'));
        $errors = [];

        $from = InputParser::parseDate($fromRaw, ['Y-m-d']);
        if ($fromRaw !== '' && $from === null) {
            $errors['from'][] = 'Podaj prawidłową datę początkową.';
        }

        $to = InputParser::parseDate($toRaw, ['Y-m-d']);
        if ($toRaw !== '' && $to === null) {
            $errors['to'][] = 'Podaj prawidłową datę końcową.';
        }

        if ($from !== null && $to !== null && $from > $to) {
            $errors['to'][] = 'Data końcowa nie może być wcześniejsza niż początkowa.';
        }

        return [['sort' => $sort, 'from' => $fromRaw, 'to' => $toRaw], $errors, $from, $to];
    }

    /**
     * Bieżące parametry listy, przekazywane dalej, aby po dodaniu/edycji/usunięciu wrócić do tego samego widoku.
     *
     * @return array<string, string>
     */
    private function filterQuery(Request $request): array
    {
        $query = [];
        foreach (['sort', 'from', 'to'] as $key) {
            $value = trim($request->query->getString($key));
            if ($value !== '') {
                $query[$key] = $value;
            }
        }

        return $query;
    }

    private function redirectToCategory(MeasurementCategory $category, Request $request): Response
    {
        return $this->redirectToRoute('app_measurement_index', ['id' => $category->getId()] + $this->filterQuery($request));
    }

    /**
     * @return array{measured_at: string, value: string}
     */
    private function measurementData(Request $request): array
    {
        return [
            'measured_at' => trim((string) $request->request->get('measured_at')),
            'value' => InputParser::normalizeNumber((string) $request->request->get('value')),
        ];
    }

    /**
     * Walidacja po stronie serwera (WF-14, WN-11): poprawna data oraz liczba mieszcząca się w DECIMAL(15, 4).
     *
     * @param array{measured_at: string, value: string} $data
     *
     * @return array{0: array<string, list<string>>, 1: ?\DateTimeImmutable}
     */
    private function validateMeasurement(array $data): array
    {
        $errors = [];

        $measuredAt = null;
        if ($data['measured_at'] === '') {
            $errors['measured_at'][] = 'Podaj datę pomiaru.';
        } else {
            $measuredAt = InputParser::parseDate($data['measured_at'], self::DATETIME_FORMATS);
            if ($measuredAt === null) {
                $errors['measured_at'][] = 'Podaj prawidłową datę pomiaru (lata 1900-2100).';
            }
        }

        $violations = $this->validator->validate($data['value'], [
            new Assert\NotBlank(message: 'Podaj wartość pomiaru.'),
            new Assert\Regex(
                pattern: InputParser::DECIMAL_PATTERN,
                message: 'Wartość musi być liczbą (maks. 11 cyfr przed i 4 cyfry po przecinku).',
            ),
        ]);
        foreach ($violations as $violation) {
            $errors['value'][] = (string) $violation->getMessage();
        }

        return [$errors, $measuredAt];
    }
}
