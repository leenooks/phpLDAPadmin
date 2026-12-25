<?php

namespace Tests\Unit;

use Illuminate\Foundation\Testing\TestCase;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;
use LdapRecord\Connection;
use LdapRecord\Container;
use PHPUnit\Framework\Attributes\TestWith;

use App\Http\Middleware\SwapinAuthUser;
use App\Ldap\DomainConfiguration;

class SwapinAuthUserPasswordEncTest extends TestCase
{
	#[TestWith([true])]
	#[TestWith([false])]
	public function test_session_password_is_decrypted_once(bool $encrypted): void
	{
		config(['app.key'=>'base64:'.base64_encode(random_bytes(32)),'ldap.password_enc'=>$encrypted]);
		session([
			'username_encrypt'=>Crypt::encryptString('uid=test'),
			'password_encrypt'=>Crypt::encryptString('userpw'),
		]);

		// Stop before Server queries the root DSE on a live LDAP server.
		$stop = new \LogicException('Configuration captured');
		$connection = $this->createMock(Connection::class);
		$connection->expects($this->once())->method('setConfiguration')
			->with($this->callback(function (DomainConfiguration $config) {
				$this->assertSame('uid=test',$config->get('username'));
				$this->assertSame('userpw',$config->get('password'));

				return TRUE;
			}))
			->willThrowException($stop);

		$original = Container::getInstance();
		try {
			Container::getNewInstance()->addConnection($connection,config('ldap.default'));
			$this->expectExceptionObject($stop);
			(new SwapinAuthUser)->handle(Request::create('/'),fn()=>response());
		} finally {
			Container::setInstance($original);
		}
	}
}