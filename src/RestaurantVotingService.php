<?php

declare(strict_types=1);

final class RestaurantVotingService
{
    public function __construct(private readonly Database $database)
    {
    }

    public function currentVoteDate(): string
    {
        $data = $this->database->read();
        $changed = $this->ensureCurrentVoteDate($data);
        if ($changed) {
            $this->database->write($data);
        }

        return (string) $data['current_vote_date'];
    }

    public function advanceVotingDay(): string
    {
        $data = $this->database->read();
        $this->ensureCurrentVoteDate($data);

        $currentDate = new DateTimeImmutable((string) $data['current_vote_date']);
        $dayOfWeek = (int) $currentDate->format('N');
        if ($dayOfWeek >= 5) {
            throw new RuntimeException('A semana de votacao ja esta em sexta-feira.');
        }

        $nextDate = $currentDate->modify('+1 day');
        $data['current_vote_date'] = $nextDate->format('Y-m-d');
        $this->database->write($data);

        return (string) $data['current_vote_date'];
    }

    public function resetSimulation(): string
    {
        $data = $this->database->read();
        $data['votes'] = [];
        $data['daily_winners'] = [];
        $data['next_vote_id'] = 1;
        $data['next_daily_winner_id'] = 1;
        $data['current_vote_date'] = $this->mondayReferenceDate()->format('Y-m-d');
        $this->database->write($data);

        return (string) $data['current_vote_date'];
    }

    public function listRestaurants(): array
    {
        $data = $this->database->read();
        $restaurants = $data['restaurants'] ?? [];

        usort($restaurants, static fn (array $a, array $b): int => strcmp($a['name'], $b['name']));
        return $restaurants;
    }

    public function registerVote(string $professionalName, int $restaurantId, ?DateTimeImmutable $now = null): void
    {
        $data = $this->database->read();
        $professionalName = trim($professionalName);
        if ($professionalName === '') {
            throw new InvalidArgumentException('Informe seu nome para votar.');
        }

        if ($this->restaurantNameById($restaurantId, $data) === null) {
            throw new InvalidArgumentException('Restaurante invalido.');
        }

        $now = $now ?? new DateTimeImmutable('now');
        $date = $now->format('Y-m-d');

        $alreadyVoted = false;
        $normalizedProfessionalName = $this->normalizeName($professionalName);
        foreach ($data['votes'] as $vote) {
            $sameName = $this->normalizeName((string) $vote['professional_name']) === $normalizedProfessionalName;
            if ($sameName && substr((string) $vote['voted_at'], 0, 10) === $date) {
                $alreadyVoted = true;
                break;
            }
        }

        if ($alreadyVoted) {
            throw new RuntimeException('Voce ja votou hoje. Cada profissional pode votar apenas uma vez por dia.');
        }

        $data['votes'][] = [
            'id' => (int) ($data['next_vote_id'] ?? 1),
            'professional_name' => $professionalName,
            'restaurant_id' => $restaurantId,
            'voted_at' => $now->format('Y-m-d H:i:s'),
        ];
        $data['next_vote_id'] = (int) ($data['next_vote_id'] ?? 1) + 1;
        $this->database->write($data);
    }

    public function getPartialWinner(string $voteDate): ?array
    {
        $data = $this->database->read();
        $finalWinner = $this->getFinalWinner($voteDate, $data);
        if ($finalWinner !== null) {
            return $finalWinner + ['is_final' => true];
        }

        $blockedRestaurantIds = $this->blockedRestaurantIdsForWeek($voteDate, $data);
        $candidate = $this->candidateWinner($voteDate, $blockedRestaurantIds, $data);
        if ($candidate === null) {
            return null;
        }

        return $candidate + ['is_final' => false];
    }

    public function closeVoting(string $voteDate): ?array
    {
        $data = $this->database->read();
        $finalWinner = $this->getFinalWinner($voteDate, $data);
        if ($finalWinner !== null) {
            return $finalWinner;
        }

        $blockedRestaurantIds = $this->blockedRestaurantIdsForWeek($voteDate, $data);
        $candidate = $this->candidateWinner($voteDate, $blockedRestaurantIds, $data);
        if ($candidate === null) {
            return null;
        }

        $data['daily_winners'][] = [
            'id' => (int) ($data['next_daily_winner_id'] ?? 1),
            'vote_date' => $voteDate,
            'restaurant_id' => $candidate['restaurant_id'],
            'decided_at' => (new DateTimeImmutable('now'))->format('Y-m-d H:i:s'),
        ];
        $data['next_daily_winner_id'] = (int) ($data['next_daily_winner_id'] ?? 1) + 1;
        $this->database->write($data);

        return $this->getFinalWinner($voteDate, $data);
    }

    public function todayVotes(string $voteDate): array
    {
        $data = $this->database->read();
        $totals = [];
        $votersByRestaurant = [];

        foreach ($data['votes'] as $vote) {
            if (substr((string) $vote['voted_at'], 0, 10) !== $voteDate) {
                continue;
            }
            $restaurantId = (int) $vote['restaurant_id'];
            $totals[$restaurantId] = ($totals[$restaurantId] ?? 0) + 1;
            $votersByRestaurant[$restaurantId][] = (string) $vote['professional_name'];
        }

        $result = [];
        foreach ($totals as $restaurantId => $totalVotes) {
            $name = $this->restaurantNameById($restaurantId, $data);
            if ($name === null) {
                continue;
            }
            $voters = $votersByRestaurant[$restaurantId] ?? [];
            $result[] = [
                'restaurant_name' => $name,
                'total_votes' => $totalVotes,
                'voters' => $voters,
                'voters_label' => $this->formatNames($voters),
            ];
        }

        usort(
            $result,
            static fn (array $a, array $b): int =>
                ($b['total_votes'] <=> $a['total_votes']) ?: strcmp($a['restaurant_name'], $b['restaurant_name'])
        );

        return $result;
    }

    private function getFinalWinner(string $voteDate, array $data): ?array
    {
        foreach ($data['daily_winners'] as $winner) {
            if ($winner['vote_date'] !== $voteDate) {
                continue;
            }

            $name = $this->restaurantNameById((int) $winner['restaurant_id'], $data);
            if ($name === null) {
                return null;
            }

            return [
                'restaurant_id' => (int) $winner['restaurant_id'],
                'restaurant_name' => $name,
            ];
        }

        return null;
    }

    private function blockedRestaurantIdsForWeek(string $voteDate, array $data): array
    {
        $date = new DateTimeImmutable($voteDate);
        $weekStart = $date->modify('monday this week')->format('Y-m-d');
        $weekEnd = $date->modify('sunday this week')->format('Y-m-d');

        $ids = [];
        foreach ($data['daily_winners'] as $winner) {
            if ($winner['vote_date'] >= $weekStart && $winner['vote_date'] <= $weekEnd) {
                $ids[] = (int) $winner['restaurant_id'];
            }
        }

        return array_values(array_unique($ids));
    }

    private function candidateWinner(string $voteDate, array $blockedRestaurantIds, array $data): ?array
    {
        $totals = [];
        foreach ($data['votes'] as $vote) {
            if (substr((string) $vote['voted_at'], 0, 10) !== $voteDate) {
                continue;
            }
            $restaurantId = (int) $vote['restaurant_id'];
            if (in_array($restaurantId, $blockedRestaurantIds, true)) {
                continue;
            }
            $totals[$restaurantId] = ($totals[$restaurantId] ?? 0) + 1;
        }

        if ($totals === []) {
            return null;
        }

        $candidates = [];
        foreach ($totals as $restaurantId => $totalVotes) {
            $name = $this->restaurantNameById($restaurantId, $data);
            if ($name === null) {
                continue;
            }
            $candidates[] = [
                'restaurant_id' => $restaurantId,
                'restaurant_name' => $name,
                'total_votes' => $totalVotes,
            ];
        }

        if ($candidates === []) {
            return null;
        }

        usort(
            $candidates,
            static fn (array $a, array $b): int =>
                ($b['total_votes'] <=> $a['total_votes']) ?: strcmp($a['restaurant_name'], $b['restaurant_name'])
        );

        return $candidates[0];
    }

    private function restaurantNameById(int $restaurantId, array $data): ?string
    {
        foreach ($data['restaurants'] as $restaurant) {
            if ((int) $restaurant['id'] === $restaurantId) {
                return (string) $restaurant['name'];
            }
        }

        return null;
    }

    private function ensureCurrentVoteDate(array &$data): bool
    {
        if (isset($data['current_vote_date']) && is_string($data['current_vote_date']) && $data['current_vote_date'] !== '') {
            return false;
        }

        $data['current_vote_date'] = $this->mondayReferenceDate()->format('Y-m-d');
        return true;
    }

    private function mondayReferenceDate(): DateTimeImmutable
    {
        $base = new DateTimeImmutable('today');
        $dayOfWeek = (int) $base->format('N');
        if ($dayOfWeek > 5) {
            return $base->modify('monday next week');
        }

        return $base->modify('monday this week');
    }

    private function normalizeName(string $value): string
    {
        $value = trim($value);
        $value = preg_replace('/\s+/', ' ', $value) ?? $value;
        return mb_strtolower($value);
    }

    private function formatNames(array $names): string
    {
        $cleanNames = array_values(
            array_filter(
                array_map(static fn (mixed $name): string => trim((string) $name), $names),
                static fn (string $name): bool => $name !== ''
            )
        );

        if ($cleanNames === []) {
            return '';
        }

        if (count($cleanNames) === 1) {
            return $cleanNames[0];
        }

        if (count($cleanNames) === 2) {
            return $cleanNames[0] . ' e ' . $cleanNames[1];
        }

        $last = array_pop($cleanNames);
        return implode(', ', $cleanNames) . ' e ' . $last;
    }
}

