<?php

declare(strict_types=1);

namespace App\Command;

use App\Entity\Goal;
use App\Entity\Measurement;
use App\Entity\MeasurementCategory;
use App\Entity\User;
use App\Repository\MeasurementCategoryRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Component\Console\Attribute\AsCommand;
use Symfony\Component\Console\Command\Command;
use Symfony\Component\Console\Input\InputInterface;
use Symfony\Component\Console\Input\InputOption;
use Symfony\Component\Console\Output\OutputInterface;
use Symfony\Component\Console\Style\SymfonyStyle;

/**
 * Dodaje przykładowe kategorie z pomiarami (i celami) do konta wskazanego użytkownika - do testowania wykresów.
 *
 * Dane są losowane ze stałym ziarnem, więc przy tej samej dacie końcowej są zawsze identyczne.
 * Istniejące dane użytkownika nie są zmieniane.
 */
#[AsCommand(name: 'app:demo-data', description: 'Dodaje przykładowe kategorie i pomiary do konta użytkownika')]
final class DemoDataCommand extends Command
{
    private const SEED = 20261209;
    private const DEFAULT_END_DATE = '2026-12-09';
    private const CATEGORY_NAMES = ['Waga', 'Bieganie', 'Sen', 'Temperatura w pokoju'];

    public function __construct(
        private readonly EntityManagerInterface $entityManager,
        private readonly UserRepository $userRepository,
        private readonly MeasurementCategoryRepository $categoryRepository,
    ) {
        parent::__construct();
    }

    protected function configure(): void
    {
        $this
            ->addOption('email', null, InputOption::VALUE_REQUIRED, 'E-mail użytkownika (można pominąć, gdy w bazie jest tylko jeden)')
            ->addOption('end-date', null, InputOption::VALUE_REQUIRED, 'Data ostatniego dnia danych (RRRR-MM-DD lub "today")', self::DEFAULT_END_DATE)
            ->addOption('force', null, InputOption::VALUE_NONE, 'Dodaj dane nawet wtedy, gdy użytkownik ma już kategorie o tych nazwach');
    }

    protected function execute(InputInterface $input, OutputInterface $output): int
    {
        $io = new SymfonyStyle($input, $output);

        $user = $this->resolveUser($input->getOption('email'), $io);
        if ($user === null) {
            return Command::FAILURE;
        }

        $endDate = \DateTimeImmutable::createFromFormat('!Y-m-d', $input->getOption('end-date') === 'today' ? date('Y-m-d') : (string) $input->getOption('end-date'));
        if ($endDate === false) {
            $io->error('Nieprawidłowa data w --end-date. Użyj formatu RRRR-MM-DD albo "today".');

            return Command::FAILURE;
        }

        $existing = array_map(
            static fn (MeasurementCategory $c): string => (string) $c->getName(),
            $this->categoryRepository->findBy(['user' => $user, 'name' => self::CATEGORY_NAMES]),
        );
        if ($existing !== [] && !$input->getOption('force')) {
            $io->error(sprintf('Użytkownik ma już kategorie: %s. Usuń je albo uruchom komendę z --force (powstaną duplikaty).', implode(', ', array_unique($existing))));

            return Command::FAILURE;
        }

        $counts = $this->generate($user, $endDate->setTime(12, 0));
        $this->entityManager->flush();

        $io->table(['Kategoria', 'Pomiary'], array_map(null, array_keys($counts), array_values($counts)));
        $io->success(sprintf('Dodano %d pomiarów dla %s.', array_sum($counts), $user->getUserIdentifier()));

        return Command::SUCCESS;
    }

    private function resolveUser(?string $email, SymfonyStyle $io): ?User
    {
        if ($email !== null) {
            $user = $this->userRepository->findOneBy(['email' => $email]);
            if ($user === null) {
                $io->error(sprintf('Nie znaleziono użytkownika %s.', $email));
            }

            return $user;
        }

        $users = $this->userRepository->findBy([], limit: 2);
        if (\count($users) === 1) {
            return $users[0];
        }

        $io->error($users === [] ? 'W bazie nie ma użytkowników - najpierw załóż konto.' : 'W bazie jest kilku użytkowników - wskaż jednego opcją --email.');

        return null;
    }

    /**
     * Kolejność wywołań mt_rand() ma znaczenie - jej zmiana zmieni wygenerowane wartości.
     *
     * @return array<string, int>
     */
    private function generate(User $user, \DateTimeImmutable $now): array
    {
        mt_srand(self::SEED);
        $counts = [];

        // 1. Waga: 120 dni, poranne pomiary z lukami, trend spadkowy z plateau; cel: spadek do 80 kg.
        $start = $now->modify('-120 days');
        $category = $this->category($user, 'Waga', 'kg', 'Poranny pomiar wagi na czczo.', $start);
        $n = 0;
        for ($d = 0; $d <= 120; $d++) {
            if (mt_rand(1, 100) > 82) {
                continue; // ok. 18% dni bez pomiaru
            }
            $trend = 92.4 - 0.075 * $d + ($d > 50 && $d < 70 ? 0.075 * ($d - 50) : 0) - ($d >= 70 ? 1.5 : 0);
            $at = $start->modify("+$d days")->setTime(6 + mt_rand(0, 2), mt_rand(0, 59));
            $this->measurement($category, $at, round($trend + $this->noise(0.5), 1));
            $n++;
        }
        $this->goal($category, '80', new \DateTimeImmutable('2027-03-31'), 'decrease', $start);
        $counts['Waga (cel: spadek do 80 kg)'] = $n;

        // 2. Bieganie: wt/czw/nd przez pół roku, rosnący dystans; cel: wzrost do 12 km, bez terminu.
        $start = $now->modify('-182 days');
        $category = $this->category($user, 'Bieganie', 'km', 'Dystans pojedynczego treningu.', $start);
        $n = 0;
        for ($d = 0; $d <= 182; $d++) {
            $day = $start->modify("+$d days");
            if (!\in_array((int) $day->format('N'), [2, 4, 7], true) || mt_rand(1, 100) <= 12) {
                continue;
            }
            $isLong = $day->format('N') === '7';
            $at = $day->setTime($isLong ? 9 : 18, mt_rand(0, 59));
            $base = 3.0 + 7.0 * ($d / 182);
            $this->measurement($category, $at, round(max(2.0, $base * ($isLong ? 1.3 : 1.0) + $this->noise(0.8)), 2));
            $n++;
        }
        $this->goal($category, '12', null, 'increase', $start);
        $counts['Bieganie (cel: wzrost do 12 km)'] = $n;

        // 3. Sen: codziennie przez 60 dni, dłużej w weekendy; bez celu.
        $start = $now->modify('-60 days');
        $category = $this->category($user, 'Sen', 'h', 'Czas snu poprzedniej nocy.', $start);
        for ($d = 0; $d < 60; $d++) {
            $day = $start->modify("+$d days");
            $weekend = \in_array((int) $day->format('N'), [6, 7], true);
            $this->measurement($category, $day->setTime(7, mt_rand(0, 45)), round(($weekend ? 8.4 : 6.9) + $this->noise(0.9), 2));
        }
        $counts['Sen (bez celu)'] = 60;

        // 4. Temperatura w pokoju: co godzinę przez 14 dni - gęste dane do testowania przybliżania.
        $start = $now->modify('-14 days')->setTime(0, 0);
        $category = $this->category($user, 'Temperatura w pokoju', '°C', 'Odczyt z czujnika co godzinę.', $start);
        for ($h = 0; $h < 14 * 24; $h++) {
            $at = $start->modify("+$h hours");
            $daily = 1.6 * sin(((int) $at->format('G') - 9) / 24 * 2 * M_PI); // najcieplej po południu
            $this->measurement($category, $at, round(20.8 + $daily + $this->noise(0.3), 1));
        }
        $counts['Temperatura w pokoju (bez celu, co godzinę)'] = 14 * 24;

        return $counts;
    }

    private function noise(float $amplitude): float
    {
        return (mt_rand() / mt_getrandmax() * 2 - 1) * $amplitude;
    }

    private function category(User $user, string $name, string $unit, string $description, \DateTimeImmutable $createdAt): MeasurementCategory
    {
        $category = (new MeasurementCategory())
            ->setName($name)
            ->setUnit($unit)
            ->setDescription($description)
            ->setCreatedAt($createdAt)
            ->setUser($user);
        $this->entityManager->persist($category);

        return $category;
    }

    private function measurement(MeasurementCategory $category, \DateTimeImmutable $at, float $value): void
    {
        $this->entityManager->persist((new Measurement())
            ->setMeasuredAt($at)
            ->setValue(number_format($value, 4, '.', ''))
            ->setCreatedAt($at->modify('+2 minutes'))
            ->setCategory($category));
    }

    private function goal(MeasurementCategory $category, string $targetValue, ?\DateTimeImmutable $targetDate, string $direction, \DateTimeImmutable $createdAt): void
    {
        $goal = (new Goal())
            ->setTargetValue($targetValue)
            ->setTargetDate($targetDate)
            ->setDirection($direction)
            ->setCreatedAt($createdAt);
        $category->setGoal($goal);
        $this->entityManager->persist($goal);
    }
}
