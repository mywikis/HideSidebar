<?php

namespace MediaWiki\Extension\HideSidebar\Tests\Integration;

use HideSidebarHooks;
use MediaWikiIntegrationTestCase;
use ReflectionMethod;

/**
 * Integration tests for the HideSidebar extension.
 *
 * These tests run under the real MediaWiki service container and exercise
 * what the unit tests cannot reach:
 *
 * - Registration: the extension is loaded and its hook handler is registered
 *   with the HookContainer.
 * - The anonymous-user path, which builds a real Special:UserLogin URL
 *   through the SpecialPageFactory service.
 * - Temporary accounts, which are registered but must be treated like
 *   logged-out users.
 * - The login link's text, which comes from the hidesidebar-login message.
 * - End-to-end behaviour: a real skin's buildSidebar() output for anonymous,
 *   temporary, and registered users.
 *
 * @group HideSidebar
 * @group Database
 * @coversDefaultClass \HideSidebarHooks
 */
class HideSidebarHooksIntegrationTest extends MediaWikiIntegrationTestCase {

	// ---------------------------------------------------------------
	// Helpers
	// ---------------------------------------------------------------

	/**
	 * Build a real skin whose context carries the given user.
	 *
	 * The default "fallback" skin ships with core, so most tests do not
	 * depend on any skin being installed.
	 *
	 * @param \MediaWiki\User\User|\User $user
	 * @param string $skinName
	 * @param string|null $languageCode Interface language; null for the default
	 * @return \MediaWiki\Skin\Skin|\Skin
	 */
	private function makeSkin( $user, string $skinName = 'fallback', ?string $languageCode = null ) {
		$context = new \RequestContext();
		$context->setUser( $user );
		if ( $languageCode !== null ) {
			$context->setLanguage( $languageCode );
		}
		$context->setTitle(
			$this->getServiceContainer()->getTitleFactory()->makeTitle( NS_MAIN, 'HideSidebar test' )
		);

		$skin = $this->getServiceContainer()->getSkinFactory()->makeSkin( $skinName );
		$skin->setContext( $context );
		$context->setSkin( $skin );

		return $skin;
	}

	/**
	 * Whether core's Skin::buildSidebar() appends a "Special pages" item.
	 *
	 * MediaWiki 1.44 (only) calls the private Skin::appendSpecialPagesLinkIfAbsent()
	 * after SidebarBeforeOutput. It adds an 'n-specialpages' navigation item
	 * when none is present, and calls wfDeprecated(). It is absent in 1.43
	 * and was removed in 1.45. This is core behaviour the extension cannot
	 * influence.
	 *
	 * @return bool
	 */
	private function coreAppendsSpecialPagesLink(): bool {
		$skinClass = class_exists( 'MediaWiki\\Skin\\Skin' ) ? 'MediaWiki\\Skin\\Skin' : 'Skin';

		// method_exists() also sees private methods.
		return method_exists( $skinClass, 'appendSpecialPagesLinkIfAbsent' );
	}

	/**
	 * Build the sidebar of a fresh skin for the given user.
	 *
	 * On MediaWiki 1.44 the deprecation raised by core's own
	 * appendSpecialPagesLinkIfAbsent() is silenced; the 'n-specialpages'
	 * item it adds is kept in the result (see coreAppendsSpecialPagesLink()).
	 * Use stripCoreSpecialPagesItem() to remove it before asserting.
	 *
	 * @param \MediaWiki\User\User|\User $user
	 * @return array
	 */
	private function buildSidebarFor( $user ): array {
		$this->ignoreCoreSpecialPagesDeprecation();

		return $this->makeSkin( $user )->buildSidebar();
	}

	/**
	 * Silence the deprecation MediaWiki 1.44 raises from its own
	 * appendSpecialPagesLinkIfAbsent() whenever a skin builds its sidebar.
	 */
	private function ignoreCoreSpecialPagesDeprecation(): void {
		if ( $this->coreAppendsSpecialPagesLink() && method_exists( $this, 'filterDeprecated' ) ) {
			$this->filterDeprecated( '/appendSpecialPagesLinkIfAbsent/' );
		}
	}

	/**
	 * Remove the item core 1.44 adds to the navigation section itself, so
	 * assertions see only what the extension and the skin produced.
	 *
	 * @param array $sidebar
	 * @return array
	 */
	private function stripCoreSpecialPagesItem( array $sidebar ): array {
		if ( isset( $sidebar['navigation'] ) ) {
			$sidebar['navigation'] = array_values( array_filter(
				$sidebar['navigation'],
				static function ( $item ) {
					return ( $item['id'] ?? null ) !== 'n-specialpages';
				}
			) );
		}

		return $sidebar;
	}

	/**
	 * @param string $ip
	 * @return \MediaWiki\User\User|\User
	 */
	private function makeAnonUser( string $ip = '127.0.0.1' ) {
		return $this->getServiceContainer()->getUserFactory()->newAnonymous( $ip );
	}

	/**
	 * @return \MediaWiki\User\User|\User
	 */
	private function makeRegisteredUser() {
		return $this->getTestUser()->getUser();
	}

	/**
	 * Turn on temporary accounts, keeping this release's other defaults.
	 */
	private function enableTempAccounts(): void {
		$config = $this->getServiceContainer()->getMainConfig()->get( 'AutoCreateTempUser' );
		$config['enabled'] = true;
		$this->overrideConfigValues( [ 'AutoCreateTempUser' => $config ] );
	}

	/**
	 * Create a temporary account. Turns temporary accounts on first.
	 *
	 * @return \MediaWiki\User\User|\User
	 */
	private function makeTempUser() {
		$this->enableTempAccounts();
		$requestClass = class_exists( 'MediaWiki\\Request\\FauxRequest' )
			? 'MediaWiki\\Request\\FauxRequest' : 'FauxRequest';

		$status = $this->getServiceContainer()->getTempUserCreator()->create( null, new $requestClass() );
		$this->assertTrue( $status->isOK(), 'The temporary account must be created' );

		$user = $status->getUser();
		$this->assertTrue( $user->isRegistered(), 'A temporary account is a registered user' );
		$this->assertTrue( $user->isTemp(), 'The account must be a temporary account' );

		return $user;
	}

	/**
	 * The sidebar the extension must leave for anonymous users: the login
	 * link, followed by the Tools and Languages sections of the sidebar the
	 * skin built, unchanged.
	 *
	 * @param array $sidebar The sidebar the skin built
	 * @return array
	 */
	private function getExpectedAnonSidebar( array $sidebar = [] ): array {
		$expected = [
			'navigation' => [
				[
					'text' => 'Login',
					'href' => \SpecialPage::getTitleFor( 'Userlogin' )->getLocalURL(),
					'id' => 'n-login',
					'active' => '',
				],
			],
		];
		foreach ( [ 'TOOLBOX', 'LANGUAGES' ] as $section ) {
			if ( array_key_exists( $section, $sidebar ) ) {
				$expected[$section] = $sidebar[$section];
			}
		}

		return $expected;
	}

	/**
	 * A sidebar with every kind of section a skin can build.
	 *
	 * @return array
	 */
	private function getFullSidebar(): array {
		return [
			'navigation' => [
				[
					'text' => 'Main page',
					'href' => '/wiki/Main_Page',
					'id' => 'n-mainpage-description',
					'active' => false,
				],
			],
			'Custom heading' => [
				[ 'text' => 'Internal', 'href' => '/wiki/Internal', 'id' => 'n-internal', 'active' => false ],
			],
			'TOOLBOX' => [
				'whatlinkshere' => [ 'text' => 'What links here', 'href' => '/wiki/Special:WhatLinksHere' ],
			],
			'LANGUAGES' => [],
		];
	}

	// ---------------------------------------------------------------
	// Registration
	// ---------------------------------------------------------------

	/**
	 * @coversNothing
	 */
	public function testExtensionIsLoaded(): void {
		$registry = \ExtensionRegistry::getInstance();

		$this->assertTrue( $registry->isLoaded( 'HideSidebar' ), 'HideSidebar must be loaded' );
	}

	/**
	 * @coversNothing
	 */
	public function testHookClassIsAutoloaded(): void {
		$this->assertTrue( class_exists( HideSidebarHooks::class ), 'HideSidebarHooks must be autoloadable' );
	}

	/**
	 * Verify that the extension registers a SidebarBeforeOutput handler.
	 * This catches mistakes in the "Hooks" section of extension.json.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testSidebarBeforeOutputHookIsRegistered(): void {
		$hookContainer = $this->getServiceContainer()->getHookContainer();

		$this->assertTrue(
			$hookContainer->isRegistered( 'SidebarBeforeOutput' ),
			'SidebarBeforeOutput hook must be registered by the extension'
		);

		// getHandlerDescriptions() names each handler; it is not available
		// on every supported release.
		if ( method_exists( $hookContainer, 'getHandlerDescriptions' ) ) {
			$this->assertContains(
				'HideSidebarHooks::efHideSidebar',
				$hookContainer->getHandlerDescriptions( 'SidebarBeforeOutput' )
			);
		}
	}

	/**
	 * The handler names the global SpecialPage class, which became an alias
	 * of MediaWiki\SpecialPage\SpecialPage in 1.41. Fail clearly if a release
	 * drops the alias, rather than with a fatal error on every anonymous
	 * page view.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testGlobalSpecialPageClassIsAvailable(): void {
		$this->assertTrue(
			class_exists( 'SpecialPage' ),
			'The global SpecialPage class used by HideSidebarHooks must exist on this release'
		);
	}

	/**
	 * The handler does not implement core's SidebarBeforeOutputHook
	 * interface, so PHP cannot catch signature drift against core. Compare
	 * the signatures wherever the interface exists.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testHandlerSignatureMatchesCoreInterface(): void {
		$interface = 'MediaWiki\\Hook\\SidebarBeforeOutputHook';
		if ( !interface_exists( $interface ) ) {
			$this->markTestSkipped( "$interface is not available on this MediaWiki version" );
		}

		$expected = new ReflectionMethod( $interface, 'onSidebarBeforeOutput' );
		$actual = new ReflectionMethod( HideSidebarHooks::class, 'efHideSidebar' );

		$this->assertSame( $expected->getNumberOfParameters(), $actual->getNumberOfParameters() );
		foreach ( $expected->getParameters() as $index => $parameter ) {
			$this->assertSame(
				$parameter->isPassedByReference(),
				$actual->getParameters()[$index]->isPassedByReference(),
				"Parameter #$index must match the by-reference mode of $interface"
			);
		}
	}

	// ---------------------------------------------------------------
	// Direct handler calls
	// ---------------------------------------------------------------

	/**
	 * Anonymous users must get a sidebar whose only link of the wiki's own
	 * is the login link, whatever the skin built. Tools and Languages stay.
	 *
	 * @covers ::efHideSidebar
	 * @dataProvider provideSidebarsForAnon
	 * @param array $sidebar
	 */
	public function testAnonymousUserSidebarIsReplacedWithLoginLink( array $sidebar ): void {
		$bar = $sidebar;

		$result = HideSidebarHooks::efHideSidebar( $this->makeSkin( $this->makeAnonUser() ), $bar );

		$this->assertTrue( $result, 'The handler must not abort the hook chain' );
		$this->assertSame( $this->getExpectedAnonSidebar( $sidebar ), $bar );
	}

	/**
	 * @return array[]
	 */
	public static function provideSidebarsForAnon(): array {
		return [
			'empty sidebar' => [ [] ],
			'navigation only' => [ [
				'navigation' => [
					[ 'text' => 'Main page', 'href' => '/wiki/Main_Page', 'id' => 'n-mainpage-description' ],
				],
			] ],
			'existing login link' => [ [
				'navigation' => [
					[ 'text' => 'Login', 'href' => '/old', 'id' => 'n-login', 'active' => '' ],
				],
			] ],
			'custom section, toolbox and languages' => [ [
				'Custom heading' => [ [ 'text' => 'Internal', 'href' => '/wiki/Internal' ] ],
				'TOOLBOX' => [ 'print' => [ 'text' => 'Printable version' ] ],
				'LANGUAGES' => [ [ 'text' => 'Deutsch', 'href' => '//de.example.org/' ] ],
			] ],
			'empty toolbox and languages' => [ [
				'navigation' => [ [ 'text' => 'Main page', 'href' => '/wiki/Main_Page' ] ],
				'TOOLBOX' => [],
				'LANGUAGES' => [],
			] ],
		];
	}

	/**
	 * Anonymity is decided by the user, not by the address it came from.
	 *
	 * @covers ::efHideSidebar
	 * @dataProvider provideAnonymousIps
	 * @param string $ip
	 */
	public function testAnonymousUserFromAnyAddressIsHidden( string $ip ): void {
		$bar = $this->getFullSidebar();

		HideSidebarHooks::efHideSidebar( $this->makeSkin( $this->makeAnonUser( $ip ) ), $bar );

		$this->assertSame( $this->getExpectedAnonSidebar( $this->getFullSidebar() ), $bar );
	}

	/**
	 * @return array[]
	 */
	public static function provideAnonymousIps(): array {
		return [
			'IPv4 loopback' => [ '127.0.0.1' ],
			'IPv4 public' => [ '203.0.113.7' ],
			'IPv6' => [ '2001:db8::1' ],
		];
	}

	/**
	 * The login link must point at Special:UserLogin on this wiki, and must
	 * follow $wgArticlePath.
	 *
	 * @covers ::efHideSidebar
	 * @dataProvider provideArticlePaths
	 * @param string $articlePath
	 * @param string $expectedHref
	 */
	public function testLoginLinkFollowsArticlePath( string $articlePath, string $expectedHref ): void {
		$this->overrideConfigValues( [
			'ArticlePath' => $articlePath,
			'Script' => '/w/index.php',
			'LanguageCode' => 'en',
		] );
		$bar = [];

		HideSidebarHooks::efHideSidebar( $this->makeSkin( $this->makeAnonUser() ), $bar );

		$this->assertSame( $expectedHref, $bar['navigation'][0]['href'] );
	}

	/**
	 * @return array[]
	 */
	public static function provideArticlePaths(): array {
		return [
			'short URLs' => [ '/wiki/$1', '/wiki/Special:UserLogin' ],
			'index.php URLs' => [ '/w/index.php?title=$1', '/w/index.php?title=Special:UserLogin' ],
		];
	}

	/**
	 * Registered users must see the sidebar the skin built, untouched.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testRegisteredUserSidebarIsUnchanged(): void {
		$sidebar = $this->getFullSidebar();
		$bar = $sidebar;

		$result = HideSidebarHooks::efHideSidebar( $this->makeSkin( $this->makeRegisteredUser() ), $bar );

		$this->assertTrue( $result );
		$this->assertSame( $sidebar, $bar );
	}

	// ---------------------------------------------------------------
	// Temporary accounts
	// ---------------------------------------------------------------

	/**
	 * Temporary accounts are registered, so isAnon() is false for them, but
	 * they must get the same login-only sidebar as logged-out users.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testTemporaryAccountSidebarIsReplacedWithLoginLink(): void {
		$skin = $this->makeSkin( $this->makeTempUser() );
		$sidebar = $this->getFullSidebar();
		$bar = $sidebar;

		$result = HideSidebarHooks::efHideSidebar( $skin, $bar );

		$this->assertTrue( $result, 'The handler must not abort the hook chain' );
		$this->assertSame( $this->getExpectedAnonSidebar( $sidebar ), $bar );
	}

	/**
	 * Turning temporary accounts on must not hide the sidebar from named
	 * accounts.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testNamedAccountSidebarIsUnchangedWithTempAccountsEnabled(): void {
		$this->enableTempAccounts();
		$sidebar = $this->getFullSidebar();
		$bar = $sidebar;

		HideSidebarHooks::efHideSidebar( $this->makeSkin( $this->makeRegisteredUser() ), $bar );

		$this->assertSame( $sidebar, $bar );
	}

	/**
	 * @covers ::efHideSidebar
	 */
	public function testBuildSidebarForTemporaryAccountIsHidden(): void {
		$sidebar = $this->stripCoreSpecialPagesItem( $this->buildSidebarFor( $this->makeTempUser() ) );

		$this->assertSame( $this->getExpectedAnonSidebar()['navigation'], $sidebar['navigation'] );
		$this->assertSame(
			[ 'navigation', 'TOOLBOX', 'LANGUAGES' ],
			array_keys( $sidebar ),
			'Temporary accounts must get only the login link, Tools and Languages'
		);
	}

	// ---------------------------------------------------------------
	// Login link text
	// ---------------------------------------------------------------

	/**
	 * The message must be loaded from i18n/en.json, so English wikis keep
	 * the link text they had before it became translatable.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testLoginLinkTextIsEnglishByDefault(): void {
		$this->assertTrue( wfMessage( 'hidesidebar-login' )->exists(), 'hidesidebar-login must be registered' );

		$bar = [];
		HideSidebarHooks::efHideSidebar( $this->makeSkin( $this->makeAnonUser(), 'fallback', 'en' ), $bar );

		$this->assertSame( 'Login', $bar['navigation'][0]['text'] );
	}

	/**
	 * The link text must come from the hidesidebar-login message, in the
	 * user's interface language rather than the wiki's content language. The
	 * qqx pseudo-language renders every message as its key.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testLoginLinkTextFollowsUserLanguage(): void {
		$this->overrideConfigValues( [ 'LanguageCode' => 'en' ] );
		$bar = [];

		HideSidebarHooks::efHideSidebar( $this->makeSkin( $this->makeAnonUser(), 'fallback', 'qqx' ), $bar );

		$this->assertSame( '(hidesidebar-login)', $bar['navigation'][0]['text'] );
	}

	// ---------------------------------------------------------------
	// Through the HookContainer
	// ---------------------------------------------------------------

	/**
	 * Running SidebarBeforeOutput through the real HookContainer must hide
	 * the sidebar for anonymous users. This exercises the registration and
	 * the by-reference passing of the sidebar together.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testHookRunHidesSidebarForAnonymousUser(): void {
		$skin = $this->makeSkin( $this->makeAnonUser() );
		$bar = $this->getFullSidebar();

		$this->getServiceContainer()->getHookContainer()->run( 'SidebarBeforeOutput', [ $skin, &$bar ] );

		$this->assertSame( $this->getExpectedAnonSidebar( $this->getFullSidebar() ), $bar );
	}

	/**
	 * @covers ::efHideSidebar
	 */
	public function testHookRunKeepsSidebarForRegisteredUser(): void {
		$skin = $this->makeSkin( $this->makeRegisteredUser() );
		$sidebar = $this->getFullSidebar();
		$bar = $sidebar;

		$this->getServiceContainer()->getHookContainer()->run( 'SidebarBeforeOutput', [ $skin, &$bar ] );

		$this->assertSame( $sidebar, $bar );
	}

	// ---------------------------------------------------------------
	// End to end through Skin::buildSidebar()
	// ---------------------------------------------------------------

	/**
	 * A real skin must build a sidebar whose only link of the wiki's own is
	 * the login link for anonymous users, followed by core's Tools and
	 * Languages sections.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testBuildSidebarForAnonymousUserHasOnlyLoginLink(): void {
		$sidebar = $this->stripCoreSpecialPagesItem( $this->buildSidebarFor( $this->makeAnonUser() ) );

		$this->assertSame( $this->getExpectedAnonSidebar()['navigation'], $sidebar['navigation'] );
		$this->assertSame(
			[ 'navigation', 'TOOLBOX', 'LANGUAGES' ],
			array_keys( $sidebar ),
			'Anonymous users must get only the login link, Tools and Languages'
		);
	}

	/**
	 * Tools and Languages are built by core, not by MediaWiki:Sidebar, and
	 * must reach anonymous users exactly as core built them. Version 2.1.2
	 * dropped both on every skin.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testBuildSidebarForAnonymousUserKeepsToolsAndLanguages(): void {
		$sidebar = $this->buildSidebarFor( $this->makeAnonUser() );

		$this->clearHook( 'SidebarBeforeOutput' );
		$unfiltered = $this->buildSidebarFor( $this->makeAnonUser() );

		$this->assertArrayHasKey( 'TOOLBOX', $sidebar, 'Anonymous users must keep the Tools section' );
		$this->assertArrayHasKey( 'LANGUAGES', $sidebar, 'Anonymous users must keep the Languages section' );
		$this->assertNotEmpty( $unfiltered['TOOLBOX'], 'Core must build a non-empty Tools section' );
		$this->assertSame( $unfiltered['TOOLBOX'], $sidebar['TOOLBOX'] );
		$this->assertSame( $unfiltered['LANGUAGES'], $sidebar['LANGUAGES'] );
	}

	/**
	 * Minerva Neue passes $sidebar['TOOLBOX'] to an array-typed parameter
	 * when it builds the page actions of an article. Version 2.1.2 removed
	 * that section, so every article viewed while logged out on Minerva
	 * failed with a TypeError.
	 *
	 * Skipped unless the MinervaNeue skin is installed; CI installs it.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testMinervaRendersArticleForAnonymousUser(): void {
		if ( !\ExtensionRegistry::getInstance()->isLoaded( 'MinervaNeue' ) ) {
			$this->markTestSkipped( 'The MinervaNeue skin is not installed' );
		}

		$this->ignoreCoreSpecialPagesDeprecation();
		$skin = $this->makeSkin( $this->makeAnonUser(), 'minerva' );
		$data = $skin->getTemplateData();

		$this->assertIsArray(
			$data['data-minerva-page-actions'],
			'Minerva must build the page actions of an article for anonymous users'
		);
		$this->assertSame(
			'n-login',
			$skin->buildSidebar()['navigation'][0]['id'],
			'The sidebar must still be hidden on Minerva'
		);
	}

	/**
	 * Document the MediaWiki 1.44 core behaviour: after SidebarBeforeOutput,
	 * core appends its own "Special pages" item to the navigation section.
	 * The extension's login link is still there, ahead of it.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testAnonymousSidebarOnCoreThatAppendsSpecialPagesLink(): void {
		if ( !$this->coreAppendsSpecialPagesLink() ) {
			$this->markTestSkipped( 'Only MediaWiki 1.44 appends a Special pages item after the hook' );
		}

		$sidebar = $this->buildSidebarFor( $this->makeAnonUser() );

		$this->assertSame(
			[ 'n-login', 'n-specialpages' ],
			array_column( $sidebar['navigation'], 'id' )
		);
	}

	/**
	 * A real skin must build its normal sidebar for registered users.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testBuildSidebarForRegisteredUserIsNotHidden(): void {
		$sidebar = $this->buildSidebarFor( $this->makeRegisteredUser() );

		$ids = array_column( $sidebar['navigation'] ?? [], 'id' );
		$this->assertNotContains( 'n-login', $ids, 'Registered users must not get the login link' );
		$this->assertContains( 'n-mainpage-description', $ids, 'Registered users must get the default navigation' );
	}

	/**
	 * With the sidebar cache on, a sidebar built for one audience must not
	 * leak to the other. SidebarBeforeOutput runs after core's cache lookup,
	 * so the cached (full) sidebar is filtered again on every build.
	 *
	 * UseDatabaseMessages must be on: the test setup turns it off, which
	 * disables MessageCache and makes Skin::buildSidebar() mark the sidebar
	 * uncacheable, so the cache would never be hit. A SkinBuildSidebar
	 * counter proves the later builds are served from the cache.
	 *
	 * @covers ::efHideSidebar
	 */
	public function testSidebarsForDifferentUsersDoNotLeakWithSidebarCacheEnabled(): void {
		$wanClass = class_exists( 'Wikimedia\\ObjectCache\\WANObjectCache' )
			? 'Wikimedia\\ObjectCache\\WANObjectCache' : 'WANObjectCache';
		$hashClass = class_exists( 'Wikimedia\\ObjectCache\\HashBagOStuff' )
			? 'Wikimedia\\ObjectCache\\HashBagOStuff' : 'HashBagOStuff';

		$this->overrideConfigValues( [ 'EnableSidebarCache' => true, 'UseDatabaseMessages' => true ] );
		$this->setService( 'MainWANObjectCache', new $wanClass( [ 'cache' => new $hashClass() ] ) );

		$count = 0;
		$this->setTemporaryHook( 'SkinBuildSidebar', static function ( ...$args ) use ( &$count ) {
			$count++;
		} );

		// Registered first, so the full sidebar is what gets cached.
		$registeredSidebar = $this->stripCoreSpecialPagesItem(
			$this->buildSidebarFor( $this->makeRegisteredUser() )
		);
		$anonSidebar = $this->stripCoreSpecialPagesItem( $this->buildSidebarFor( $this->makeAnonUser() ) );
		$registeredAgain = $this->stripCoreSpecialPagesItem(
			$this->buildSidebarFor( $this->makeRegisteredUser() )
		);

		$this->assertSame( 1, $count, 'The sidebar must be served from the cache after the first build' );
		$this->assertSame( $this->getExpectedAnonSidebar()['navigation'], $anonSidebar['navigation'] );
		$this->assertSame(
			[ 'navigation', 'TOOLBOX', 'LANGUAGES' ],
			array_keys( $anonSidebar ),
			'Anonymous users must get only the login link, Tools and Languages'
		);
		$this->assertContains(
			'n-mainpage-description',
			array_column( $registeredSidebar['navigation'], 'id' ),
			'Registered users must keep the full navigation'
		);
		$this->assertSame( $registeredSidebar, $registeredAgain );
	}
}
