<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\Course;
use App\Entity\CoursePrice;
use PHPUnit\Framework\TestCase;

final class CourseTest extends TestCase
{
    /** @dataProvider prices */
    public function testOnlyAnExplicitZeroEuroPriceMakesACourseFree(array $prices, bool $expected): void
    {
        $course = new Course();
        foreach ($prices as [$currency, $amount]) {
            $course->addCoursePrice((new CoursePrice())->setCurrency($currency)->setPrice($amount));
        }

        self::assertSame($expected, $course->isFree());
    }

    public static function prices(): array
    {
        return [
            'no price' => [[], false],
            'zero euros' => [[['EUR', 0]], true],
            'one cent' => [[['EUR', 1]], false],
            'negative amount' => [[['EUR', -1]], false],
            'zero dollars only' => [[['USD', 0]], false],
            'zero dollars and paid euros' => [[['USD', 0], ['EUR', 1000]], false],
            'paid dollars and zero euros' => [[['USD', 1000], ['EUR', 0]], true],
            'first euro price is authoritative' => [[['EUR', 1000], ['EUR', 0]], false],
            'lowercase currency' => [[['eur', 0]], true],
        ];
    }
}
