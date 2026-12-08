<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\Api\ArticleApiController;
use App\Controller\ArticleController;
use App\Entity\Article;
use App\Entity\User;
use App\Repository\ArticleRepository;
use App\Service\ArticleImageStorage;
use App\Service\ArticlePublicationNotifier;
use App\Service\LearnerArticlePresenter;
use App\Service\MailerService;
use App\Service\NotificationService;
use App\Service\PublicCommunityFeedPresenter;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\File\UploadedFile;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\RequestStack;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Symfony\Component\HtmlSanitizer\HtmlSanitizerInterface;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;

final class ArticleUploadSecurityTest extends TestCase
{
    /** @dataProvider uploadActions */
    public function testExecutableUploadsAreRejectedWithoutWritingOrRemovingExistingMedia(string $action): void
    {
        $source = tempnam(sys_get_temp_dir(), 'article-upload-');
        file_put_contents($source, 'Plain text audit marker');
        $user = (new User())->setUsername('Author')->setEmail('author@example.test')->setRoles(['ROLE_EMPLOYEE']);
        $article = (new Article())->setTitre('Existing article')->setDescription('Existing content')->setAuthor($user)->setImage('previous.png');
        (new \ReflectionProperty(Article::class, 'id'))->setValue($article, 7);
        $request = new Request([], ['title' => 'Article', 'description' => 'Content'], [], [], ['image' => new UploadedFile($source, 'audit.php', 'text/plain', UPLOAD_ERR_OK, true)], ['REQUEST_METHOD' => 'POST']);
        $request->setSession(new Session(new MockArraySessionStorage()));
        $requests = new RequestStack();
        $requests->push($request);
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($user, 'main', $user->getRoles()));
        $urls = $this->createMock(UrlGeneratorInterface::class);
        $urls->method('generate')->willReturn('/articles');
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $container->set('request_stack', $requests);
        $container->set('router', $urls);
        $em = $this->createMock(EntityManagerInterface::class);
        $em->expects(self::never())->method('persist');
        $em->expects(self::never())->method('flush');
        $articles = $this->createMock(ArticleRepository::class);
        $articles->method('findOneBy')->willReturn(null);
        $em->method('getRepository')->willReturn($articles);
        $notifications = $this->createMock(NotificationService::class);
        $notifications->expects(self::never())->method('createEntityNotification');
        $mailer = $this->createMock(MailerService::class);
        $mailer->expects(self::never())->method('send');
        $storage = new ArticleImageStorage(sys_get_temp_dir());

        try {
            if (str_starts_with($action, 'api')) {
                $sanitizer = $this->createMock(HtmlSanitizerInterface::class);
                $controller = new ArticleApiController(new LearnerArticlePresenter(new PublicCommunityFeedPresenter($urls, $sanitizer)));
                $controller->setContainer($container);
                $response = $action === 'api_create'
                    ? $controller->create($request, $em, new ArticlePublicationNotifier($notifications, $mailer, $urls, new NullLogger()), $storage)
                    : $controller->updateMedia($article, $request, $em, $storage);
                self::assertSame(422, $response->getStatusCode());
            } else {
                $controller = new ArticleController();
                $controller->setContainer($container);
                $response = $action === 'web_create'
                    ? $controller->create($request, $em, $notifications, $mailer, $storage)
                    : $controller->edit($article, $request, $em, $storage);
                self::assertSame(302, $response->getStatusCode());
                self::assertNotEmpty($request->getSession()->getFlashBag()->get('error'));
            }
            self::assertSame('previous.png', $article->getImage());
        } finally {
            if (is_file($source)) unlink($source);
        }
    }

    public static function uploadActions(): array
    {
        return ['web create' => ['web_create'], 'web edit' => ['web_edit'], 'API create' => ['api_create'], 'API media update' => ['api_update']];
    }
}
