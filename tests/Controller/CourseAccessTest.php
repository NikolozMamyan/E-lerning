<?php

declare(strict_types=1);

namespace App\Tests\Controller;

use App\Controller\Api\CoursesApiController;
use App\Controller\CoursesController;
use App\Entity\Course;
use App\Entity\CoursePrice;
use App\Entity\User;
use App\Entity\Video;
use App\Repository\CategoryRepository;
use App\Repository\CourseRepository;
use App\Repository\EnrollmentRepository;
use App\Repository\ProgressRepository;
use App\Repository\QuizAttemptRepository;
use App\Repository\VideoRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Routing\Generator\UrlGeneratorInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Twig\Environment;

final class CourseAccessTest extends TestCase
{
    /** @dataProvider accessScenarios */
    public function testWebAndApiAccessRespectFreePricingAndAuthentication(?int $price, bool $authenticated, bool $accessible): void
    {
        $course = (new Course())->setTitle('Training');
        (new \ReflectionProperty(Course::class, 'id'))->setValue($course, 1);
        if ($price !== null) {
            $course->addCoursePrice((new CoursePrice())->setCurrency('EUR')->setPrice($price));
        }
        $video = (new Video())->setTitle('Lesson')->setDuration(60)->setUrl('https://example.test/lesson');
        (new \ReflectionProperty(Video::class, 'id'))->setValue($video, 2);
        $course->addVideo($video);
        $courses = $this->createMock(CourseRepository::class);
        $courses->method('find')->willReturn($course);
        $courses->method('findBy')->willReturn([$course]);
        $videos = $this->createMock(VideoRepository::class);
        $videos->method('find')->willReturn($video);
        $enrollments = $this->createMock(EnrollmentRepository::class);
        $enrollments->method('findOneBy')->willReturn(null);
        $progress = $this->createMock(ProgressRepository::class);
        $attempts = $this->createMock(QuizAttemptRepository::class);
        $entityManager = $this->createMock(EntityManagerInterface::class);
        $entityManager->expects(self::never())->method('persist');
        $entityManager->expects(self::never())->method('flush');
        $tokens = new TokenStorage();
        if ($authenticated) {
            $tokens->setToken(new UsernamePasswordToken(new User(), 'main', ['ROLE_EMPLOYEE']));
        }
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $twig = $this->createMock(Environment::class);
        if (!$authenticated && $price === 0) {
            $twig->expects(self::never())->method('render');
            $urls = $this->createMock(UrlGeneratorInterface::class);
            $urls->expects(self::once())->method('generate')->with('show_login', [])->willReturn('/login');
            $container->set('router', $urls);
        } else {
            $twig->expects(self::once())->method('render')
                ->with($accessible ? 'courses/show.html.twig' : 'courses/locked.html.twig', self::isType('array'))
                ->willReturn('<main>Course</main>');
        }
        $container->set('twig', $twig);
        $request = Request::create('/courses/1-training');
        $request->attributes->set('_route', 'app_public_course_show');
        $web = new CoursesController();
        $web->setContainer($container);

        $response = $web->show(1, 'training', null, $courses, $videos, $attempts, $progress, $request, $enrollments, $entityManager);

        if (!$authenticated && $price === 0) {
            self::assertInstanceOf(RedirectResponse::class, $response);
            self::assertSame('/login', $response->getTargetUrl());
        } else {
            self::assertSame(200, $response->getStatusCode());
        }

        $api = new CoursesApiController();
        $api->setContainer($container);
        $data = json_decode($api->show(1, $request, $courses, $videos, $progress, $enrollments, $entityManager, $attempts)->getContent(), true);
        self::assertSame($accessible, $data['hasAccess']);
        self::assertSame($accessible, isset($data['videos'][0]['url']));

        $response = $api->video(1, 2, $request, $courses, $videos, $progress, $enrollments);
        self::assertSame($accessible ? 200 : 403, $response->getStatusCode());
        $categories = $this->createMock(CategoryRepository::class);
        $categories->method('findBy')->willReturn([]);
        $data = json_decode($api->list($courses, $progress, $enrollments, $categories)->getContent(), true);
        self::assertSame($accessible, $data['courses'][0]['hasAccess']);
    }

    public static function accessScenarios(): array
    {
        return [
            'free signed-in course' => [0, true, true],
            'free course requires sign-in' => [0, false, false],
            'paid course without purchase' => [10000, true, false],
            'course without a price' => [null, true, false],
        ];
    }
}
