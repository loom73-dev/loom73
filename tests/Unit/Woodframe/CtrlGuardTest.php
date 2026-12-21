<?php

declare(strict_types=1);

namespace Loom73\Tests\Unit\Woodframe;

use Loom73\Beam\QueryResult;
use Loom73\Heddle\Auth;
use Loom73\Tests\Fixtures\Woodframe\GuardController;
use Loom73\Tests\Fixtures\Woodframe\RedirectIntercepted;
use PDO;
use PHPUnit\Framework\TestCase;

require_once ROOT_DIR . '/tests/Fixtures/Woodframe/GuardController.php';

/**
 * Verifies guard decisions and redirect destinations with the real Auth role checks.
 */
final class CtrlGuardTest extends TestCase
{
    public function testGuestIsRedirectedToLoginBeforeCheckingTheirRole(): void
    {
        $controller = $this->controller(false, 'admin');

        $this->expectException(RedirectIntercepted::class);
        $this->expectExceptionMessage('/user/login');

        $controller->adminAction();
    }

    public function testAuthenticatedUserCanPassTheAuthenticationGuard(): void
    {
        $controller = $this->controller(true, 'user');

        self::assertTrue($controller->authenticatedAction());
    }

    public function testNonAdminIsRedirectedToForbidden(): void
    {
        $controller = $this->controller(true, 'user');

        $this->expectException(RedirectIntercepted::class);
        $this->expectExceptionMessage('/main/forbidden');

        $controller->adminAction();
    }

    public function testAdminCanContinueAfterTheAdminGuard(): void
    {
        $controller = $this->controller(true, 'admin');

        self::assertTrue($controller->adminAction());
    }

    public function testEditorGuardAllowsAdminsAndEditors(): void
    {
        self::assertTrue($this->controller(true, 'admin')->editorAction());
        self::assertTrue($this->controller(true, 'editor')->editorAction());
    }

    public function testEditorGuardRejectsOrdinaryUsers(): void
    {
        $controller = $this->controller(true, 'user');

        $this->expectException(RedirectIntercepted::class);
        $this->expectExceptionMessage('/main/forbidden');

        $controller->editorAction();
    }

    public function testAbilityGuardAllowsAnAuthorizedUser(): void
    {
        $controller = $this->controller(true, 'user');

        self::assertTrue($controller->abilityAction('view_content'));
    }

    public function testAbilityGuardRejectsAUserWithoutPermission(): void
    {
        $controller = $this->controller(true, 'user');

        $this->expectException(RedirectIntercepted::class);
        $this->expectExceptionMessage('/main/forbidden');

        $controller->abilityAction('edit_content');
    }

    public function testUnknownAbilityIsDeniedEvenToAdmins(): void
    {
        $controller = $this->controller(true, 'admin');

        $this->expectException(RedirectIntercepted::class);
        $this->expectExceptionMessage('/main/forbidden');

        $controller->abilityAction('unknown_ability');
    }

    public function testAbilityGuardRedirectsGuestsToLogin(): void
    {
        $controller = $this->controller(false, 'admin');

        $this->expectException(RedirectIntercepted::class);
        $this->expectExceptionMessage('/user/login');

        $controller->abilityAction('view_content');
    }

    public function testAbilityGuardDeniesAccessWhenAuthIsUnavailable(): void
    {
        $controller = new GuardController(true);

        $this->expectException(RedirectIntercepted::class);
        $this->expectExceptionMessage('/main/forbidden');

        $controller->abilityAction('view_content');
    }

    /** Helper Method to mock the Auth model */
    private function controller(
        bool $authenticated,
        string $role
    ): GuardController {
        $pdo = $this->createMock(PDO::class);
        $pdo->expects(self::never())->method('prepare');

        $user = QueryResult::success(
            data: [(object) ['role' => $role]]
        );

        return new GuardController(
            $authenticated,
            new Auth($pdo),
            $user
        );
    }
}