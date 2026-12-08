<?php

declare(strict_types=1);

namespace App\Tests\Entity;

use App\Entity\User;
use PHPUnit\Framework\TestCase;

final class UserPublicProfileTest extends TestCase
{
    public function testUsersWithTheSameNameHaveDistinctIdentifiersBeforePersistence(): void
    {
        $first = (new User())->setUsername('Jean Dupont');
        $second = (new User())->setUsername('Jean Dupont');

        self::assertNull($first->getId());
        self::assertMatchesRegularExpression('/^[a-f0-9]{24}$/', $first->getPublicId());
        self::assertNotSame($first->getPublicId(), $second->getPublicId());
        self::assertSame($first->getProfileSlug(), $second->getProfileSlug());
    }

    /** @dataProvider displayNames */
    public function testDisplayNamesProduceUrlSafeSlugs(string $name, string $expected): void
    {
        self::assertSame($expected, (new User())->setUsername($name)->getProfileSlug());
    }

    public static function displayNames(): array
    {
        return [
            'accents and punctuation' => ['Élodie D’Ávila', 'elodie-d-avila'],
            'company name' => ['Les Consultants S.A.', 'les-consultants-s-a'],
            'empty name' => ['', 'member'],
            'only punctuation' => ['---', 'member'],
        ];
    }
}
