<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Entity\User;
use App\Repository\ArticleRepository;
use App\Repository\QuizAttemptRepository;
use App\Repository\UserRepository;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;

final class PublicProfileTest extends WebTestCase
{
    public function testAnonymousVisitorsSeeTheProfileAndPublicCanonicalLinks(): void
    {
        $user = $this->user();
        $client = $this->clientFor($user);
        $path = '/profile/jean-dupont-'.$user->getPublicId();

        $client->request('GET', $path);

        self::assertResponseIsSuccessful();
        self::assertSelectorTextContains('h1', 'Jean Dupont');
        self::assertSelectorExists('link[rel="canonical"][href="http://localhost'.$path.'"]');
        self::assertSelectorExists('a[href="'.$path.'?sort=trending#activity"]');
        $data = json_decode($client->getCrawler()->filter('script[type="application/ld+json"]')->last()->text(), true);
        self::assertSame($user->getPublicId(), $data['mainEntity']['identifier']);
        self::assertStringNotContainsString('/profile/7', $client->getResponse()->getContent());
    }

    public function testOldNumericLinksRedirectWithoutLosingTheSortOrder(): void
    {
        $user = $this->user();
        $client = $this->clientFor($user);

        $client->request('GET', '/profile/7?sort=discussed&slug=wrong&publicId=wrong');

        self::assertResponseRedirects('/profile/jean-dupont-'.$user->getPublicId().'?sort=discussed', 301);
    }

    public function testANameChangeKeepsThePublicIdentifierAndRedirectsTheOldSlug(): void
    {
        $user = $this->user();
        $publicId = $user->getPublicId();
        $user->setUsername('Jean Martin');
        $client = $this->clientFor($user);

        $client->request('GET', '/profile/jean-dupont-'.$publicId.'?sort=trending');

        self::assertSame($publicId, $user->getPublicId());
        self::assertResponseRedirects('/profile/jean-martin-'.$publicId.'?sort=trending', 301);
    }

    public function testUnknownPublicIdentifiersReturnNotFound(): void
    {
        $client = $this->clientFor($this->user());

        $client->request('GET', '/profile/jean-dupont-'.str_repeat('0', 24));

        self::assertResponseStatusCodeSame(404);
    }

    /** @dataProvider profileRoutes */
    public function testAdministratorProfilesRemainPrivate(bool $legacy): void
    {
        $user = $this->user()->setRoles(['ROLE_ADMIN']);
        $client = $this->clientFor($user);

        $client->request('GET', $legacy ? '/profile/7' : '/profile/jean-dupont-'.$user->getPublicId());

        self::assertResponseStatusCodeSame(404);
    }

    public static function profileRoutes(): array
    {
        return ['public identifier' => [false], 'legacy numeric identifier' => [true]];
    }

    private function user(): User
    {
        $user = (new User())->setUsername('Jean Dupont')->setEmail('jean@example.test')->setRoles(['ROLE_EMPLOYEE']);
        (new \ReflectionProperty(User::class, 'id'))->setValue($user, 7);

        return $user;
    }

    private function clientFor(User $user): KernelBrowser
    {
        $client = self::createClient();
        $users = $this->createMock(UserRepository::class);
        $users->method('find')->willReturnCallback(static fn ($id) => (int) $id === $user->getId() ? $user : null);
        $users->method('findOneBy')->willReturnCallback(static fn (array $criteria) => $criteria === ['publicId' => $user->getPublicId()] ? $user : null);
        self::getContainer()->set(UserRepository::class, $users);
        $articles = $this->createMock(ArticleRepository::class);
        $articles->method('findForProfile')->willReturn([]);
        $articles->method('getAuthorStats')->willReturn(['posts' => 0, 'likesReceived' => 0, 'commentsReceived' => 0]);
        self::getContainer()->set(ArticleRepository::class, $articles);
        $attempts = $this->createMock(QuizAttemptRepository::class);
        $attempts->method('findPassedByUser')->willReturn([]);
        $attempts->method('countPassedCoursesByUser')->willReturn(0);
        self::getContainer()->set(QuizAttemptRepository::class, $attempts);

        return $client;
    }
}
