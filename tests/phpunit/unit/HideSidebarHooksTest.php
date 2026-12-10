<?php

namespace MediaWiki\Extension\HideSidebar\Tests\Unit;

use HideSidebarHooks;
use MediaWikiUnitTestCase;
use ReflectionClass;
use ReflectionMethod;

/**
 * Unit tests for HideSidebarHooks.
 *
 * These tests run without the MediaWiki service container, so they only
 * exercise the code path that needs no services: the one taken for
 * registered users. The anonymous-user path builds a Special:UserLogin title,
 * which needs the SpecialPageFactory service, and is covered by
 * HideSidebarHooksIntegrationTest instead.
 *
 * @coversDefaultClass \HideSidebarHooks
 */
class HideSidebarHooksTest extends MediaWikiUnitTestCase {

	/** @var string */
	private static string $skinClassName;

	/** @var string */
	private static string $userClassName;

	public static function setUpBeforeClass(): void {
		parent::setUpBeforeClass();

		// Skin moved into the MediaWiki\Skin namespace in 1.44 and User into
		// MediaWiki\User in 1.41; the other name is a class alias. Mock the
		// real class, because mocking an alias by name fails.
		self::$skinClassName = self::resolveClassName( 'MediaWiki\\Skin\\Skin', 'Skin' );
		self::$userClassName = self::resolveClassName( 'MediaWiki\\User\\User', 'User' );
	}

	/**
	 * Return the real name of the first of the given classes that exists.
	 *
	 * @param string ...$candidates Class names, newest first
	 * @return string
	 */
	private static function resolveClassName( string ...$candidates ): string {
		foreach ( $candidates as $candidate ) {
			if ( class_exists( $candidate ) ) {
				return ( new ReflectionClass( $candidate ) )->getName();
			}
		}
		throw new \LogicException( 'None of these classes exist: ' . implode( ', ', $candidates ) );
	}

	/**
	 * Build a Skin mock whose context user reports the given anonymity.
	 *
	 * @param bool $isAnon
	 * @return \MediaWiki\Skin\Skin|\Skin
	 */
	private function makeSkin( bool $isAnon ) {
		$user = $this->createMock( self::$userClassName );
		$user->expects( $this->once() )
			->method( 'isAnon' )
			->willReturn( $isAnon );

		$skin = $this->createMock( self::$skinClassName );
		$skin->expects( $this->once() )
			->method( 'getUser' )
			->willReturn( $user );

		return $skin;
	}

	// ---------------------------------------------------------------
	// Registered users
	// ---------------------------------------------------------------

	/**
	 * A registered user must see the sidebar exactly as the skin built it.
	 *
	 * @covers ::efHideSidebar
	 * @dataProvider provideSidebars
	 * @param array $sidebar
	 */
	public function testRegisteredUserSidebarIsUnchanged( array $sidebar ): void {
		$bar = $sidebar;

		HideSidebarHooks::efHideSidebar( $this->makeSkin( false ), $bar );

		$this->assertSame( $sidebar, $bar );
	}

	/**
	 * @return array[]
	 */
	public static function provideSidebars(): array {
		return [
			'empty sidebar' => [ [] ],
			'default navigation' => [ [
				'navigation' => [
					[
						'text' => 'Main page',
						'href' => '/wiki/Main_Page',
						'id' => 'n-mainpage-description',
						'active' => false,
					],
					[
						'text' => 'Recent changes',
						'href' => '/wiki/Special:RecentChanges',
						'id' => 'n-recentchanges',
						'active' => false,
					],
				],
			] ],
			'navigation, toolbox and languages' => [ [
				'navigation' => [
					[ 'text' => 'Main page', 'href' => '/wiki/Main_Page', 'id' => 'n-mainpage-description' ],
				],
				'TOOLBOX' => [
					'whatlinkshere' => [ 'text' => 'What links here', 'href' => '/wiki/Special:WhatLinksHere' ],
				],
				'LANGUAGES' => [],
			] ],
			'custom section' => [ [
				'Custom heading' => [
					[ 'text' => 'Internal link', 'href' => '/wiki/Internal', 'id' => 'n-internal' ],
				],
			] ],
		];
	}

	/**
	 * The handler must not abort the hook chain for registered users.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testRegisteredUserReturnsTrue(): void {
		$bar = [ 'navigation' => [] ];

		$this->assertTrue( HideSidebarHooks::efHideSidebar( $this->makeSkin( false ), $bar ) );
	}

	/**
	 * The user must come from the skin's own context, not from a global.
	 * makeSkin() expects getUser() and isAnon() to be called once each.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testUserIsTakenFromSkinContext(): void {
		$bar = [];

		HideSidebarHooks::efHideSidebar( $this->makeSkin( false ), $bar );
	}

	// ---------------------------------------------------------------
	// Handler signature
	// ---------------------------------------------------------------

	/**
	 * extension.json registers the handler as "HideSidebarHooks::efHideSidebar",
	 * so it must be a public static method.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testHandlerIsPublicStatic(): void {
		$method = new ReflectionMethod( HideSidebarHooks::class, 'efHideSidebar' );

		$this->assertTrue( $method->isPublic(), 'efHideSidebar must be public' );
		$this->assertTrue( $method->isStatic(), 'efHideSidebar must be static' );
	}

	/**
	 * The hook passes the sidebar by reference. If the handler took it by
	 * value, its changes would be silently lost and anonymous users would
	 * see the full sidebar.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testHandlerTakesSidebarByReference(): void {
		$method = new ReflectionMethod( HideSidebarHooks::class, 'efHideSidebar' );
		$parameters = $method->getParameters();

		$this->assertCount( 2, $parameters );
		$this->assertFalse( $parameters[0]->isPassedByReference(), 'The skin must be passed by value' );
		$this->assertTrue( $parameters[1]->isPassedByReference(), 'The sidebar must be passed by reference' );
	}
}
