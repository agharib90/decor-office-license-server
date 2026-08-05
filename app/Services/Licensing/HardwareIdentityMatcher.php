<?php

namespace App\Services\Licensing;

class HardwareIdentityMatcher
{
    public const SAME_DEVICE = 'same_device';

    public const MANUAL_REVIEW = 'manual_review';

    public const DIFFERENT_DEVICE = 'different_device';

    public function __construct(
        private readonly HardwareIdentityEvidence $evidence,
    ) {}

    public function compare(array $expected, array $candidate): array
    {
        $expected = $this->evidence->normalize($expected);
        $candidate = $this->evidence->normalize($candidate);
        $weights = (array) config('license.hardware_identity.weights', []);
        $strong = (array) config('license.hardware_identity.strong_components', []);
        $matched = [];
        $conflicting = [];
        $unavailable = [];
        $score = 0;
        $possible = 0;

        foreach (HardwareIdentityEvidence::COMPONENTS as $name) {
            $left = $expected['components'][$name];
            $right = $candidate['components'][$name];

            if ($left === null || $right === null) {
                $unavailable[] = $name;

                continue;
            }

            $weight = max(0, (int) ($weights[$name] ?? 0));
            $possible += $weight;

            if (hash_equals($left, $right)) {
                $score += $weight;
                $matched[] = $name;
            } else {
                $conflicting[] = $name;
            }
        }

        $confidence = $possible > 0 ? $score / $possible : 0.0;
        $strongConflicts = array_values(array_intersect($conflicting, $strong));
        $sameThreshold = (float) config('license.hardware_identity.same_device_threshold', 0.8);
        $differentThreshold = (float) config('license.hardware_identity.different_device_threshold', 0.45);

        $decision = match (true) {
            $possible === 0 => self::MANUAL_REVIEW,
            $confidence < $differentThreshold => self::DIFFERENT_DEVICE,
            $strongConflicts !== [] => self::MANUAL_REVIEW,
            $confidence >= $sameThreshold => self::SAME_DEVICE,
            default => self::MANUAL_REVIEW,
        };

        return [
            'score' => $score,
            'possible_score' => $possible,
            'confidence' => round($confidence, 4),
            'matched' => $matched,
            'conflicting' => $conflicting,
            'unavailable' => $unavailable,
            'strong_conflicts' => $strongConflicts,
            'decision' => $decision,
        ];
    }
}
