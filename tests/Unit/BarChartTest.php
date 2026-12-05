<?php

declare(strict_types=1);

/*
 * This file is part of the Vivace project.
 *
 * For the full copyright and license information, please view
 * the LICENSE file that was distributed with this source code.
 */

namespace App\Tests\Unit;

use App\Chart\BarChart;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BarChartTest extends TestCase
{
    /**
     * @return iterable<string, array{list<float>, float}>
     */
    public static function maxima(): iterable
    {
        yield 'weekly orders' => [[23.0, 31.0, 34.0], 40.0];
        yield 'monthly revenue' => [[62083.75, 94229.05], 100000.0];
        yield 'a round value' => [[100.0], 100.0];
        yield 'steps of 2.5' => [[9.0], 10.0];
        yield 'nothing' => [[0.0], 4.0];
    }

    /**
     * @param list<float> $values
     */
    #[DataProvider('maxima')]
    public function testTheScaleEndsAtARoundNumber(array $values, float $max): void
    {
        $chart = BarChart::create(array_map(static fn (float $value): array => ['label' => '', 'values' => [$value], 'title' => ''], $values));

        self::assertSame($max, $chart->max);
        self::assertCount(BarChart::STEPS + 1, $chart->ticks());
        self::assertSame($max, $chart->ticks()[BarChart::STEPS]);
    }

    public function testStackedBarsAddUp(): void
    {
        $chart = BarChart::create([['label' => 'Jan', 'values' => [60.0, 25.0], 'title' => 'January']], ['Business', 'Private']);

        self::assertSame(100.0, $chart->max);
        self::assertSame(0.6, $chart->share(60.0));
        self::assertFalse($chart->bars[0]['current']);
    }
}
