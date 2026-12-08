<?php

declare(strict_types=1);

namespace App\Tests\Controller\Company;

use App\Controller\Company\CompanyCoursesController;
use App\Entity\Collaboration;
use App\Entity\Course;
use App\Entity\CoursePrice;
use App\Entity\Enrollment;
use App\Entity\User;
use App\Repository\CourseRepository;
use App\Repository\EnrollmentRepository;
use App\Repository\UserRepository;
use Doctrine\ORM\EntityManagerInterface;
use PHPUnit\Framework\TestCase;
use Symfony\Component\DependencyInjection\Container;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\Exception\AccessDeniedException;
use Symfony\Component\Security\Csrf\CsrfToken;
use Symfony\Component\Security\Csrf\CsrfTokenManagerInterface;

final class CompanyCourseAssignmentTest extends TestCase
{
    /** @dataProvider assignmentScenarios */
    public function testDirectAssignmentsRequireAFreeCourseCompanyMembershipAndCsrf(bool $paid, bool $member, bool $validCsrf, bool $companyRole, bool $allowed): void
    {
        $company = (new User())->setRoles([$companyRole ? 'ROLE_COMPANY' : 'ROLE_EMPLOYEE']);
        $employee = (new User())->setEmail('employee@example.test')->setRoles(['ROLE_EMPLOYEE']);
        (new \ReflectionProperty(User::class, 'id'))->setValue($employee, 21);
        if ($member) {
            $company->addCollaborationAsCompany((new Collaboration())->setCompany($company)->setEmployee($employee));
        }
        $course = (new Course())->setTitle('Course');
        $course->addCoursePrice((new CoursePrice())->setCurrency('EUR')->setPrice($paid ? 10000 : 0));
        $courses = $this->createMock(CourseRepository::class);
        $courses->method('find')->willReturn($course);
        $users = $this->createMock(UserRepository::class);
        $users->method('findOneBy')->willReturn($employee);
        $enrollments = $this->createMock(EnrollmentRepository::class);
        $enrollments->method('findOneBy')->willReturn(null);
        $em = $this->createMock(EntityManagerInterface::class);
        if ($allowed) {
            $em->expects(self::once())->method('persist')->with(self::callback(static fn ($entity): bool => $entity instanceof Enrollment && $entity->getUser() === $employee && $entity->getCourse() === $course));
            $em->expects(self::once())->method('flush');
        } else {
            $em->expects(self::never())->method('persist');
            $em->expects(self::never())->method('flush');
        }
        $tokens = new TokenStorage();
        $tokens->setToken(new UsernamePasswordToken($company, 'main', $company->getRoles()));
        $csrf = $this->createMock(CsrfTokenManagerInterface::class);
        $csrf->method('isTokenValid')->with(self::callback(static fn (CsrfToken $token): bool => $token->getId() === 'company_checkout'))->willReturn($validCsrf);
        $container = new Container();
        $container->set('security.token_storage', $tokens);
        $container->set('security.csrf.token_manager', $csrf);
        $controller = new CompanyCoursesController();
        $controller->setContainer($container);
        $request = Request::create('/company/course/123', 'POST', ['email' => $employee->getEmail(), '_token' => $validCsrf ? 'valid' : ''], [], [], ['HTTP_X_REQUESTED_WITH' => 'XMLHttpRequest']);

        try {
            $response = $controller->assign(123, $request, $courses, $users, $enrollments, $em);
            self::assertSame($allowed ? 200 : 403, $response->getStatusCode());
            self::assertSame($allowed, json_decode($response->getContent(), true)['success']);
        } catch (AccessDeniedException $exception) {
            self::assertFalse($allowed);
        }
    }

    public static function assignmentScenarios(): array
    {
        return [
            'paid course for a team member requires checkout' => [true, true, true, true, false],
            'paid course for an outsider cannot be assigned' => [true, false, true, true, false],
            'free course requires CSRF' => [false, true, false, true, false],
            'free course requires a team relationship' => [false, false, true, true, false],
            'employee cannot assign a course' => [false, true, true, false, false],
            'free course can be assigned to a team member' => [false, true, true, true, true],
        ];
    }
}
