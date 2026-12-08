<?php

declare(strict_types=1);

namespace App\Tests\Template;

use App\Entity\Article;
use App\Entity\User;
use Symfony\Bundle\FrameworkBundle\Test\KernelTestCase;
use Symfony\Component\DomCrawler\Crawler;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Session\Session;
use Symfony\Component\HttpFoundation\Session\Storage\MockArraySessionStorage;
use Twig\Environment;

final class ArticleContentSecurityTest extends KernelTestCase
{
    /** @dataProvider articleViews */
    public function testExistingContentIsSanitizedWithoutLosingRichText(string $template, string $selector): void
    {
        self::bootKernel();
        $container = self::getContainer();
        $request = Request::create('https://learning.example.test/articles/7-audit');
        $request->setSession(new Session(new MockArraySessionStorage()));
        $container->get('request_stack')->push($request);
        $container->get('router')->getContext()->fromRequest($request);
        $author = (new User())->setUsername('Author')->setEmail('author@example.test')->setRoles(['ROLE_EMPLOYEE']);
        $content = '<p><strong>Safe formatting</strong> <a href="https://example.test/">Safe link</a></p>'
            .'<script>window.__auditMarker = 1;</script><img src="x" onerror="window.__auditMarker = 1">'
            .'<svg onload="window.__auditMarker = 1"></svg><a href="javascript:window.__auditMarker=1">Bad link</a>'
            .'</textarea><img src="x" onerror="window.__auditMarker=1">';
        $article = (new Article())->setTitre('Audit')->setDescription($content)->setAuthor($author);
        (new \ReflectionProperty(Article::class, 'id'))->setValue($article, 7);
        $twig = $container->get(Environment::class);
        $context = ['article' => $article, 'author' => $author, 'description' => $content];
        $html = $selector === '' || $template === 'components/feed/_article_card.html.twig'
            ? $twig->render($template, $context)
            : $twig->load($template)->renderBlock('body', $context);
        $crawler = new Crawler($html);
        $safeHtml = $selector === '' ? $html : ($selector === '#editor-output' ? $crawler->filter($selector)->text() : $crawler->filter($selector)->html());
        $safe = new Crawler('<div>'.$safeHtml.'</div>');

        self::assertCount(0, $safe->filter('script, img, svg, [onerror], [onload], a[href^="javascript:"]'));
        self::assertStringContainsString('<strong>Safe formatting</strong>', $safeHtml);
        self::assertCount(1, $safe->filter('a[href="https://example.test/"]'));
    }

    public static function articleViews(): array
    {
        return [
            'feed and profile cards' => ['components/feed/_article_card.html.twig', '.article-body'],
            'public article' => ['article/show.html.twig', '.article-body'],
            'administrator article' => ['admin/admin_detail.html.twig', '.card-body.article-content'],
            'article editor' => ['article/edit.html.twig', '#editor-output'],
            'notification email' => ['emails/new_article.html.twig', ''],
        ];
    }
}
