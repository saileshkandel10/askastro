<?php

namespace App\Modules\Astrology\Services;

use App\Modules\Astrology\Support\Vedic;

/**
 * Ashtakoota (36-point) compatibility from the two Moon positions.
 * Partner A takes the classical "groom" role in asymmetric tables and
 * partner B the "bride" role; this convention is documented in reports.
 * Tables follow the standard North-Indian Ashtakoota system.
 */
class AshtakootaMatcher
{
    /**
     * @param  array{sign: int, nakshatra_index: int}  $a  Moon of partner A
     * @param  array{sign: int, nakshatra_index: int}  $b  Moon of partner B
     * @return array<string, mixed>
     */
    public function match(array $a, array $b): array
    {
        $categories = [
            $this->varna($a, $b),
            $this->vashya($a, $b),
            $this->tara($a, $b),
            $this->yoni($a, $b),
            $this->grahaMaitri($a, $b),
            $this->gana($a, $b),
            $this->bhakoot($a, $b),
            $this->nadi($a, $b),
        ];
        $total = array_sum(array_column($categories, 'score'));

        return [
            'total' => $total,
            'max' => 36,
            'categories' => $categories,
            'verdict_key' => match (true) {
                $total >= 28 => 'app.astrology.matchmaking.verdict.excellent',
                $total >= 21 => 'app.astrology.matchmaking.verdict.good',
                $total >= 18 => 'app.astrology.matchmaking.verdict.acceptable',
                default => 'app.astrology.matchmaking.verdict.low',
            },
        ];
    }

    private function category(string $key, float $score, float $max, array $detail = []): array
    {
        return [
            'key' => $key,
            'name_key' => "app.astrology.matchmaking.kootas.{$key}",
            'score' => $score,
            'max' => $max,
            'detail' => $detail,
        ];
    }

    private function varna(array $a, array $b): array
    {
        // Water=Brahmin(4), Fire=Kshatriya(3), Earth=Vaishya(2), Air=Shudra(1)
        $rank = fn (int $sign) => match (Vedic::SIGN_ELEMENT[$sign]) {
            'water' => 4, 'fire' => 3, 'earth' => 2, default => 1,
        };
        $score = $rank($a['sign']) >= $rank($b['sign']) ? 1.0 : 0.0;

        return $this->category('varna', $score, 1);
    }

    private function vashya(array $a, array $b): array
    {
        // Sign-level groups (half-sign refinements documented as omitted).
        $group = fn (int $sign) => match ($sign) {
            0, 1, 8, 9 => 'quadruped',          // Ar Ta Sg Cp
            2, 5, 6, 10 => 'human',             // Ge Vi Li Aq
            3, 11 => 'water',                   // Cn Pi
            4 => 'wild',                        // Le
            default => 'insect',                // Sc
        };
        $ga = $group($a['sign']);
        $gb = $group($b['sign']);
        $score = match (true) {
            $ga === $gb => 2.0,
            ($ga === 'human' && $gb === 'quadruped') || ($ga === 'quadruped' && $gb === 'human') => 1.0,
            ($ga === 'human' && $gb === 'water') || ($ga === 'water' && $gb === 'human') => 1.0,
            ($ga === 'quadruped' && $gb === 'water') || ($ga === 'water' && $gb === 'quadruped') => 1.0,
            $ga === 'wild' || $gb === 'wild' => 0.0,
            default => 0.5,
        };

        return $this->category('vashya', $score, 2, ['a' => $ga, 'b' => $gb]);
    }

    private function tara(array $a, array $b): array
    {
        $good = [2, 4, 6, 8, 9];
        $tara = fn (int $from, int $to) => ((($to - $from) % 27 + 27) % 27) % 9 + 1;
        $score = (in_array($tara($a['nakshatra_index'], $b['nakshatra_index']), $good, true) ? 1.5 : 0.0)
            + (in_array($tara($b['nakshatra_index'], $a['nakshatra_index']), $good, true) ? 1.5 : 0.0);

        return $this->category('tara', $score, 3);
    }

    private function yoni(array $a, array $b): array
    {
        [$animalA, $genderA] = Vedic::NAKSHATRA_YONI[$a['nakshatra_index']];
        [$animalB, $genderB] = Vedic::NAKSHATRA_YONI[$b['nakshatra_index']];
        $enemies = [
            ['horse', 'buffalo'], ['elephant', 'lion'], ['sheep', 'monkey'],
            ['snake', 'mongoose'], ['dog', 'deer'], ['cat', 'rat'], ['cow', 'tiger'],
        ];
        $isEnemy = collect($enemies)->contains(
            fn (array $pair) => ($pair[0] === $animalA && $pair[1] === $animalB)
                || ($pair[0] === $animalB && $pair[1] === $animalA)
        );
        $score = match (true) {
            $animalA === $animalB && $genderA !== $genderB => 4.0,
            $animalA === $animalB => 3.0,
            $isEnemy => 0.0,
            default => 2.0,
        };

        return $this->category('yoni', $score, 4, ['a' => $animalA, 'b' => $animalB]);
    }

    private function grahaMaitri(array $a, array $b): array
    {
        $lordA = Vedic::SIGN_LORDS[$a['sign']];
        $lordB = Vedic::SIGN_LORDS[$b['sign']];
        if ($lordA === $lordB) {
            return $this->category('graha_maitri', 5.0, 5, ['a' => $lordA, 'b' => $lordB]);
        }
        $relation = function (string $from, string $to): string {
            [$friends, $enemies] = Vedic::FRIENDSHIP[$from] ?? [[], []];
            if (in_array($to, $friends, true)) {
                return 'friend';
            }
            if (in_array($to, $enemies, true)) {
                return 'enemy';
            }

            return 'neutral';
        };
        $pair = [$relation($lordA, $lordB), $relation($lordB, $lordA)];
        sort($pair);
        $score = match (implode('-', $pair)) {
            'friend-friend' => 5.0,
            'friend-neutral' => 4.0,
            'neutral-neutral' => 3.0,
            'enemy-friend' => 1.0,
            'enemy-neutral' => 0.5,
            default => 0.0, // enemy-enemy
        };

        return $this->category('graha_maitri', $score, 5, ['a' => $lordA, 'b' => $lordB]);
    }

    private function gana(array $a, array $b): array
    {
        $ga = Vedic::NAKSHATRA_GANA[$a['nakshatra_index']];
        $gb = Vedic::NAKSHATRA_GANA[$b['nakshatra_index']];
        $matrix = [
            'deva' => ['deva' => 6.0, 'manushya' => 5.0, 'rakshasa' => 1.0],
            'manushya' => ['deva' => 5.0, 'manushya' => 6.0, 'rakshasa' => 0.0],
            'rakshasa' => ['deva' => 1.0, 'manushya' => 0.0, 'rakshasa' => 6.0],
        ];

        return $this->category('gana', $matrix[$ga][$gb], 6, ['a' => $ga, 'b' => $gb]);
    }

    private function bhakoot(array $a, array $b): array
    {
        $ab = Vedic::houseOf($b['sign'], $a['sign']);
        $ba = Vedic::houseOf($a['sign'], $b['sign']);
        $doshaPairs = [[6, 8], [8, 6], [9, 5], [5, 9], [2, 12], [12, 2]];
        $isDosha = in_array([$ab, $ba], $doshaPairs, true);

        return $this->category('bhakoot', $isDosha ? 0.0 : 7.0, 7, [
            'a_to_b' => $ab, 'b_to_a' => $ba, 'dosha' => $isDosha,
        ]);
    }

    private function nadi(array $a, array $b): array
    {
        $na = Vedic::NAKSHATRA_NADI[$a['nakshatra_index']];
        $nb = Vedic::NAKSHATRA_NADI[$b['nakshatra_index']];

        return $this->category('nadi', $na === $nb ? 0.0 : 8.0, 8, ['a' => $na, 'b' => $nb]);
    }
}
