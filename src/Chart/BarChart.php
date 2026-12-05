<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Chart;

/**
 * A bar chart drawn as SVG by templates/chart/bars.html.twig, without a JavaScript library: the bars, each with one
 * value per series (stacked), and a scale rounded up to a readable maximum with four steps.
 */
final readonly class BarChart
{
    public const STEPS = 4;

    /**
     * @param list<array{label: string, values: list<float>, title: string, current: bool}> $bars
     * @param list<string>                                                                  $series the names of the series, for the legend
     */
    private function __construct(
        public array $bars,
        public array $series,
        public float $max,
    ) {
    }

    /**
     * @param list<array{label: string, values: list<float>, title: string, current?: bool}> $bars
     * @param list<string>                                                                   $series
     */
    public static function create(array $bars, array $series = []): self
    {
        $highest = 0.0;
        foreach ($bars as $bar) {
            $highest = max($highest, array_sum($bar['values']));
        }

        return new self(
            array_map(static fn (array $bar): array => $bar + ['current' => false], $bars),
            $series,
            self::niceMaximum($highest),
        );
    }

    /**
     * The values of the gridlines, from 0 to the maximum.
     *
     * @return list<float>
     */
    public function ticks(): array
    {
        return array_map(fn (int $step): float => $this->max * $step / self::STEPS, range(0, self::STEPS));
    }

    /**
     * The share of the maximum a value takes, from 0 to 1.
     */
    public function share(float $value): float
    {
        return $this->max > 0 ? $value / $this->max : 0.0;
    }

    /**
     * The smallest maximum above the value whose steps are round numbers: 1, 2, 2.5 or 5 times a power of ten.
     */
    private static function niceMaximum(float $value): float
    {
        if ($value <= 0) {
            return (float) self::STEPS;
        }

        $step      = $value / self::STEPS;
        $magnitude = 10 ** floor(log10($step));
        foreach ([1, 2, 2.5, 5, 10] as $factor) {
            if ($factor * $magnitude >= $step) {
                return $factor * $magnitude * self::STEPS;
            }
        }

        return 10 * $magnitude * self::STEPS;
    }
}
