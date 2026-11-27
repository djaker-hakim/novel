<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Controllers\ProfileController;
use Novel\Core\Auth;
use Novel\Core\HttpException;
use Novel\Core\Request;
use Novel\Core\Session;
use PHPUnit\Framework\TestCase;

class ProfileTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
        $this->startSession();
        unset($_SESSION['user']);
    }

    protected function tearDown(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            $_SESSION = [];
        }
    }

    private function startSession(): void
    {
        if (session_status() === PHP_SESSION_ACTIVE) {
            return;
        }
        @session_start();
    }

    /** @param array<string,mixed> $user */
    private function loginAs(array $user): void
    {
        $this->startSession();
        $_SESSION['user'] = [
            'id'       => (string) ($user['id'] ?? ''),
            'username' => (string) ($user['username'] ?? ''),
            'name'     => (string) ($user['username'] ?? ''),
            'email'    => (string) ($user['email'] ?? ''),
            'role'     => (string) ($user['role'] ?? 'editor'),
        ];
    }

    /** @return array<string,mixed> */
    private function jsonBody(\Novel\Core\Response $res): array
    {
        $data = json_decode($res->body, true);
        $this->assertIsArray($data);
        return $data;
    }

    public function testSaveUpdatesOwnProfile(): void
    {
        $user = Auth::createUser('alice', 'alice@example.com', 'password123', 'editor');
        $this->loginAs($user);

        $controller = new ProfileController();
        $res = $controller->save(new Request('POST', '/admin/api/profile/save', [], [
            'username' => 'alice2',
            'email'    => 'alice2@example.com',
            'password' => '',
        ]));

        $this->assertSame(200, $res->status);
        $data = $this->jsonBody($res);
        $this->assertTrue($data['ok']);
        $this->assertSame('alice2', $data['user']['username']);
        $this->assertSame('alice2@example.com', $data['user']['email']);
        $this->assertSame('editor', $data['user']['role']);

        $stored = Auth::findById($user['id']);
        $this->assertNotNull($stored);
        $this->assertSame('alice2', $stored['username']);
        $this->assertSame('alice2@example.com', $stored['email']);
        $this->assertSame('editor', $stored['role']);

        $sessionUser = Auth::user();
        $this->assertNotNull($sessionUser);
        $this->assertSame('alice2', $sessionUser['username']);
    }

    public function testPasswordChangeRequiresCurrentPassword(): void
    {
        $user = Auth::createUser('alice', '', 'password123', 'designer');
        $this->loginAs($user);

        $controller = new ProfileController();
        try {
            $controller->save(new Request('POST', '/admin/api/profile/save', [], [
                'username' => 'alice',
                'email'    => '',
                'password' => 'newpassword123',
            ]));
            $this->fail('Expected current password validation');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
            $this->assertStringContainsString('Current password', $e->getMessage());
        }
    }

    public function testPasswordChangeRejectsWrongCurrentPassword(): void
    {
        $user = Auth::createUser('alice', '', 'password123', 'designer');
        $this->loginAs($user);

        $controller = new ProfileController();
        try {
            $controller->save(new Request('POST', '/admin/api/profile/save', [], [
                'username'         => 'alice',
                'email'            => '',
                'password'         => 'newpassword123',
                'current_password' => 'wrong-password',
            ]));
            $this->fail('Expected wrong current password');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
            $this->assertStringContainsString('incorrect', strtolower($e->getMessage()));
        }
    }

    public function testPasswordChangeWithCorrectCurrentPassword(): void
    {
        $user = Auth::createUser('alice', '', 'password123', 'designer');
        $this->loginAs($user);

        $controller = new ProfileController();
        $res = $controller->save(new Request('POST', '/admin/api/profile/save', [], [
            'username'         => 'alice',
            'email'            => '',
            'password'         => 'newpassword123',
            'current_password' => 'password123',
        ]));

        $this->assertSame(200, $res->status);
        $data = $this->jsonBody($res);
        $this->assertTrue($data['ok']);

        $stored = Auth::findById($user['id']);
        $this->assertNotNull($stored);
        $this->assertTrue(password_verify('newpassword123', (string) $stored['password']));
    }

    public function testProfileCannotEscalateRoleOrChangeId(): void
    {
        $user = Auth::createUser('alice', '', 'password123', 'editor');
        $this->loginAs($user);

        $controller = new ProfileController();
        $res = $controller->save(new Request('POST', '/admin/api/profile/save', [], [
            'id'       => 'other-id',
            'username' => 'alice',
            'email'    => '',
            'password' => '',
            'role'     => 'designer',
        ]));

        $this->assertSame(200, $res->status);
        $data = $this->jsonBody($res);
        $this->assertSame($user['id'], $data['user']['id']);
        $this->assertSame('editor', $data['user']['role']);

        $stored = Auth::findById($user['id']);
        $this->assertNotNull($stored);
        $this->assertSame('editor', $stored['role']);
    }

    public function testUnauthenticatedProfileSaveFails(): void
    {
        unset($_SESSION['user']);
        $controller = new ProfileController();
        try {
            $controller->save(new Request('POST', '/admin/api/profile/save', [], [
                'username' => 'alice',
            ]));
            $this->fail('Expected auth failure');
        } catch (HttpException $e) {
            $this->assertSame(401, $e->status);
        }
    }
}
