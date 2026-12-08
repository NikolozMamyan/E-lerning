<?php

declare(strict_types=1);

namespace App\Tests\Controller\Admin;

use App\Controller\AdminController;
use App\Entity\Article;
use App\Entity\Comment;
use App\Entity\Course;
use App\Entity\Subscription;
use App\Entity\User;
use App\Repository\CourseRepository;
use App\Repository\EnrollmentRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;
use Twig\Environment;

final class MutationSecurityTest extends WebTestCase
{
    public function testAdminFormsRenderValidTokensForTheirPostActions(): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $request = Request::create('https://learning.example.test/admin/subscriptions');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $container->get('request_stack')->push($request);
        $container->get('router')->getContext()->fromRequest($request);
        $twig = $container->get(Environment::class);
        $csrf = $container->get(CsrfTokenManagerInterface::class);
        $user = (new User())->setUsername('Employee')->setEmail('employee@example.test')->setRoles(['ROLE_EMPLOYEE']);
        $subscription = (new Subscription())->setUser($user)->setType('monthly')->setStartDate(new \DateTime('2026-12-01'))->setEndDate(new \DateTime('2027-12-01'));
        $article = (new Article())->setTitre('Article')->setDescription('Content')->setAuthor($user);
        $comment = (new Comment())->setAuthor($user)->setContent('Comment');
        $article->addComment($comment);
        $course = (new Course())->setTitle('Course')->setDescription('Course description');
        foreach ([$subscription, $article, $comment, $user, $course] as $entity) {
            (new \ReflectionProperty($entity::class, 'id'))->setValue($entity, 7);
        }
        $views = [
            ['admin/subscription.html.twig', ['subscriptions' => [$subscription]], '/admin/subscription/toggle/7', 'toggle_subscription_7'],
            ['admin/admin_detail.html.twig', ['article' => $article], '/admin/comments/7/delete', 'admin_delete_comment_7'],
            ['admin/admin_detail.html.twig', ['article' => $article], '/admin/articles/7/delete', 'admin_delete_article_7'],
            ['admin/admin_list.html.twig', ['articles' => [$article]], '/admin/articles/7/delete', 'admin_delete_article_7'],
        ];
        foreach ($views as [$template, $context, $action, $tokenId]) {
            $html = $twig->load($template)->renderBlock('body', $context);
            $form = (new Crawler($html))->filter('form[action="'.$action.'"]');
            self::assertCount(1, $form);
            self::assertSame('post', strtolower($form->attr('method')));
            self::assertTrue($csrf->isTokenValid(new CsrfToken($tokenId, $form->filter('input[name="_token"]')->attr('value'))));
        }
        $html = $twig->load('admin/enrollments_manage.html.twig')->renderBlock('body', ['users' => [$user], 'courses' => [$course], 'email' => null]);
        self::assertSame(1, preg_match('/token\.value = ("[^"]+");/', $html, $matches));
        self::assertTrue($csrf->isTokenValid(new CsrfToken('admin_enrollment_bulk', json_decode($matches[1], true))));
    }

    public function testStateChangingRoutesRejectGet(): void
    {
        $client = self::createClient();
        foreach (['/admin/subscription/toggle/7', '/admin/enrollment/new/34/21'] as $path) {
            $client->request('GET', $path);
            self::assertResponseStatusCodeSame(405);
        }
    }

    /** @dataProvider mutationScenarios */
    public function testMutationsRequireTheCorrectCsrfToken(string $action, string $providedToken, bool $valid): void
    {
        $tokenIds = [
            'enrollment' => 'admin_enrollment_34_21',
            'bulk' => 'admin_enrollment_bulk',
            'subscription' => 'toggle_subscription_7',
            'comment' => 'admin_delete_comment_7',
            'article' => 'admin_delete_article_7',
        ];
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->expects(self::once())->method('isTokenValid')->with(self::callback(
            static fn (CsrfToken $token): bool => $token->getId() === $tokenIds[$action] && $token->getValue() === $providedToken,
        ))->willReturn($valid);
        $request = Request::create('/admin/action', 'POST', ['_token' => $providedToken, 'userIds' => [21], 'courseIds' => [34]]);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests = new RequestStack();
        $requests->push($request);
        $admin = (new User())->setRoles(['ROLE_ADMIN']);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($admin, 'main', $admin->getRoles()));
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/admin/result');
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $container->set('security.csrf.token_manager', $csrf);
        $container->set('request_stack', $requests);
        $container->set('router', $urls);
        $controller = new AdminController();
        $controller->setContainer($container);
        $article = (new Article())->setTitre('Article');
        $comment = (new Comment())->setArticle($article);
        $subscription = (new Subscription())->setIsActive(false);
        foreach ([$article, $comment, $subscription] as $entity) {
            (new \ReflectionProperty($entity::class, 'id'))->setValue($entity, 7);
        }
        $users = $this->createMock(UserRepository::class);
        $users->method('find')->willReturn((new User())->setEmail('employee@example.test'));
        $courses = $this->createMock(CourseRepository::class);
        $courses->method('find')->willReturn(new Course());
        $enrollments = $this->createMock(EnrollmentRepository::class);
        $enrollments->method('findOneBy')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->method('getRepository')->willReturnMap([[User::class, $users], [Course::class, $courses], [\App\Entity\Enrollment::class, $enrollments]]);
        $em->expects($valid ? self::once() : self::never())->method('flush');
        $em->expects($valid && in_array($action, ['enrollment', 'bulk', 'subscription'], true) ? self::once() : self::never())->method('persist');
        $em->expects($valid && in_array($action, ['comment', 'article'], true) ? self::once() : self::never())->method('remove');
        if (!$valid) {
            $this->expectException(AccessDeniedException::class);
        }

        $response = match ($action) {
            'enrollment' => $controller->createEnrollment(34, 21, $request, $em),
            'bulk' => $controller->bulkEnrollment($request, $em),
            'subscription' => $controller->toggleSubscription($subscription, $request, $em),
            'comment' => $controller->deleteComment($comment, $request, $em),
            'article' => $controller->deleteArticle($article, $request, $em),
        };

        self::assertSame(302, $response->getStatusCode());
        if ($action === 'subscription') self::assertTrue($subscription->getIsActive());
    }

    public static function mutationScenarios(): array
    {
        $cases = [];
        foreach (['enrollment', 'bulk', 'subscription', 'comment', 'article'] as $action) {
            $cases[$action.' missing token'] = [$action, '', false];
            $cases[$action.' forged token'] = [$action, 'forged', false];
            $cases[$action.' valid token'] = [$action, 'valid', true];
        }

        return $cases;
    }
}
