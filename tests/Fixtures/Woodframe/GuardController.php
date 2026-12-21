<?php

declare(strict_types=1);

namespace Loom73\Tests\Fixtures\Woodframe;

use Loom73\Beam\QueryResult;
use Loom73\Heddle\Auth;
use Loom73\Woodframe\Ctrl;
use RuntimeException;

/** Marks a redirect while preserving its terminating control flow. */
final class RedirectIntercepted extends RuntimeException {}

/**
 * Runs the original guards without application bootstrapping or rendering.
 */
final class GuardController extends Ctrl
{
    public function __construct(
        bool $authenticated,
        ?Auth $auth = null,
        ?QueryResult $user = null
    ) {
        $this->disableRender();
        $this->isAuthenticated = $authenticated;
        $this->Auth = $auth;
        $this->user = $user;
    }

    public function authenticatedAction(): bool
    {
        $this->requireAuth();

        return true;
    }

    public function adminAction(): bool
    {
        $this->requireAdmin();

        return true;
    }

    public function editorAction(): bool
    {
        $this->requireEditor();

        return true;
    }

    public function abilityAction(string $ability): bool
    {
        $this->requireAbility($ability);

        return true;
    }

    protected function redirect(string $url): never
    {
        throw new RedirectIntercepted($url);
    }
}