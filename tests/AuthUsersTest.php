<?php
namespace Novel\Tests;

require_once __DIR__ . '/PageEnv.php';

use Novel\Core\Auth;
use Novel\Core\HttpException;
use PHPUnit\Framework\TestCase;

class AuthUsersTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        PageEnv::boot();
    }

    protected function setUp(): void
    {
        PageEnv::reset();
    }

    public function testCreateUpdateDeleteUser(): void
    {
        $admin = Auth::createUser('admin', '', 'password123', 'designer');
        $this->assertNotEmpty($admin['id']);
        $this->assertSame('admin', $admin['username']);
        $this->assertSame('', $admin['email']);
        $this->assertSame('designer', $admin['role']);

        $editor = Auth::createUser('editor', 'editor@example.com', 'password123', 'editor');
        $this->assertSame('editor', $editor['role']);

        $updated = Auth::updateUser($editor['id'], 'editor2', 'editor2@example.com', '', 'designer');
        $this->assertSame('editor2', $updated['username']);
        $this->assertSame('editor2@example.com', $updated['email']);
        $this->assertSame('designer', $updated['role']);

        $found = Auth::findById($editor['id']);
        $this->assertNotNull($found);
        $this->assertTrue(password_verify('password123', (string) $found['password']));

        Auth::deleteUser($editor['id'], $admin['id']);
        $this->assertNull(Auth::findById($editor['id']));
    }

    public function testCannotDeleteSelfOrLastAdmin(): void
    {
        $admin = Auth::createUser('admin', '', 'password123', 'admin');

        try {
            Auth::deleteUser($admin['id'], $admin['id']);
            $this->fail('Expected self-delete to fail');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }

        try {
            Auth::deleteUser($admin['id'], 'someone-else');
            $this->fail('Expected last admin delete to fail');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }

        try {
            Auth::updateUser($admin['id'], 'admin', '', '', 'editor');
            $this->fail('Expected demoting last admin to fail');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }
    }

    public function testDuplicateUsernameAndEmailRejected(): void
    {
        Auth::createUser('admin', 'a@example.com', 'password123', 'designer');
        try {
            Auth::createUser('admin', '', 'password123', 'editor');
            $this->fail('Expected duplicate username');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }
        try {
            Auth::createUser('other', 'a@example.com', 'password123', 'editor');
            $this->fail('Expected duplicate email');
        } catch (HttpException $e) {
            $this->assertSame(422, $e->status);
        }
    }

    public function testAdminRoleAndHasRoleMatrix(): void
    {
        $admin = Auth::createUser('admin', '', 'password123', 'admin');
        $this->assertSame('admin', $admin['role']);

        if (session_status() !== PHP_SESSION_ACTIVE) {
            @session_start();
        }

        $_SESSION['user'] = ['id' => $admin['id'], 'username' => 'admin', 'name' => 'admin', 'email' => '', 'role' => 'admin'];
        $this->assertTrue(Auth::hasRole(['admin']));
        $this->assertTrue(Auth::hasRole(['designer']));
        $this->assertTrue(Auth::hasRole(['editor']));
        $this->assertTrue(Auth::hasRole(['admin', 'designer']));

        $_SESSION['user']['role'] = 'designer';
        $this->assertFalse(Auth::hasRole(['admin']));
        $this->assertTrue(Auth::hasRole(['designer']));
        $this->assertTrue(Auth::hasRole(['admin', 'designer']));
        $this->assertFalse(Auth::hasRole(['editor']));

        $_SESSION['user']['role'] = 'editor';
        $this->assertFalse(Auth::hasRole(['admin']));
        $this->assertFalse(Auth::hasRole(['designer']));
        $this->assertTrue(Auth::hasRole(['editor']));
        $this->assertTrue(Auth::hasRole(['admin', 'designer', 'editor']));
    }
}
