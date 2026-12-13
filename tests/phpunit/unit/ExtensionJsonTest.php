<?php

namespace MediaWiki\Extension\HideSidebar\Tests\Unit;

use MediaWikiUnitTestCase;
use ReflectionMethod;

/**
 * Structure tests for extension.json.
 *
 * These read the manifest directly, so they catch registration mistakes
 * (a wrong hook name, a stale autoload path after a file move, a renamed
 * handler) without needing the extension to be loaded.
 *
 * @coversNothing
 */
class ExtensionJsonTest extends MediaWikiUnitTestCase {

	private const EXTENSION_DIR = __DIR__ . '/../../..';

	/**
	 * @return array Decoded extension.json
	 */
	private function getManifest(): array {
		$json = file_get_contents( self::EXTENSION_DIR . '/extension.json' );
		$this->assertIsString( $json, 'extension.json must be readable' );

		$manifest = json_decode( $json, true );
		$this->assertIsArray( $manifest, 'extension.json must be valid JSON: ' . json_last_error_msg() );

		return $manifest;
	}

	public function testManifestHasRequiredMetadata(): void {
		$manifest = $this->getManifest();

		$this->assertSame( 'HideSidebar', $manifest['name'] );
		$this->assertArrayHasKey( 'manifest_version', $manifest );
		$this->assertArrayHasKey( 'license-name', $manifest );
		$this->assertSame(
			1,
			preg_match( '/^\d+\.\d+\.\d+$/', $manifest['version'] ?? '' ),
			'version must be a MAJOR.MINOR.PATCH string'
		);
	}

	/**
	 * The extension works by handling SidebarBeforeOutput, which Skin::buildSidebar()
	 * runs after the sidebar cache lookup, so it applies on every request.
	 * SkinBuildSidebar, which it used to handle, runs inside the cached
	 * callback, so its changes would be cached together with the sidebar.
	 */
	public function testSidebarBeforeOutputHookIsRegistered(): void {
		$manifest = $this->getManifest();

		$this->assertSame(
			[ 'SidebarBeforeOutput' => 'HideSidebarHooks::efHideSidebar' ],
			$manifest['Hooks']
		);
	}

	public function testSkinBuildSidebarHookIsNotRegistered(): void {
		$this->assertArrayNotHasKey( 'SkinBuildSidebar', $this->getManifest()['Hooks'] );
	}

	/**
	 * Every class in AutoloadClasses must point at a file that exists and
	 * that declares that class.
	 */
	public function testAutoloadClassesPointAtExistingFiles(): void {
		$manifest = $this->getManifest();

		$this->assertNotEmpty( $manifest['AutoloadClasses'] );
		foreach ( $manifest['AutoloadClasses'] as $class => $path ) {
			$file = self::EXTENSION_DIR . '/' . $path;
			$this->assertFileExists( $file, "Autoload file for $class must exist" );
			$this->assertSame(
				1,
				preg_match(
					'/^\s*class\s+' . preg_quote( $class, '/' ) . '\b/m',
					file_get_contents( $file )
				),
				"$path must declare class $class"
			);
		}
	}

	/**
	 * Every hook handler must name a class the extension autoloads and a
	 * public static method on that class.
	 */
	public function testHookHandlersAreCallable(): void {
		$manifest = $this->getManifest();

		foreach ( $manifest['Hooks'] as $hook => $handler ) {
			$this->assertIsString( $handler, "Handler for $hook must be a static method name" );
			[ $class, $method ] = explode( '::', $handler, 2 );

			$this->assertArrayHasKey(
				$class,
				$manifest['AutoloadClasses'],
				"Handler class for $hook must be in AutoloadClasses"
			);
			$this->assertTrue( method_exists( $class, $method ), "$handler must exist" );

			$reflection = new ReflectionMethod( $class, $method );
			$this->assertTrue( $reflection->isPublic(), "$handler must be public" );
			$this->assertTrue( $reflection->isStatic(), "$handler must be static" );
		}
	}

	/**
	 * The EnableSidebarCache entry only documents the original author's
	 * intent. It has no runtime effect: core's own default (false) already
	 * exists before extensions load and takes precedence, and a wiki's
	 * LocalSettings value wins. The test only checks that the entry stays a
	 * plain bool, the valid manifest_version 1 form.
	 */
	public function testSidebarCacheIsDisabledByDefault(): void {
		$manifest = $this->getManifest();

		$this->assertArrayHasKey( 'EnableSidebarCache', $manifest['config'] );
		$this->assertSame( false, $manifest['config']['EnableSidebarCache'] );
	}

	/**
	 * @param string $code Language code, such as "en" or "qqq"
	 * @return array Decoded i18n file, without @metadata
	 */
	private function getMessages( string $code ): array {
		$file = self::EXTENSION_DIR . "/i18n/$code.json";
		$this->assertFileExists( $file );

		$messages = json_decode( file_get_contents( $file ), true );
		$this->assertIsArray( $messages, "i18n/$code.json must be valid JSON: " . json_last_error_msg() );
		unset( $messages['@metadata'] );

		return $messages;
	}

	public function testMessagesDirIsRegistered(): void {
		$manifest = $this->getManifest();

		$this->assertSame( [ 'HideSidebar' => [ 'i18n' ] ], $manifest['MessagesDirs'] );
		$this->assertDirectoryExists( self::EXTENSION_DIR . '/i18n' );
	}

	/**
	 * The login link's text and the extension description must come from
	 * messages, so they can be translated.
	 */
	public function testUserFacingTextIsTranslatable(): void {
		$manifest = $this->getManifest();
		$messages = $this->getMessages( 'en' );

		$this->assertArrayNotHasKey( 'description', $manifest, 'Use descriptionmsg instead' );
		$this->assertArrayHasKey( $manifest['descriptionmsg'], $messages );
		$this->assertArrayHasKey( 'hidesidebar-login', $messages );
		$this->assertNotSame( '', trim( $messages['hidesidebar-login'] ) );
	}

	/**
	 * Every English message must be documented for translators in qqq.json,
	 * and qqq.json must not document messages that do not exist.
	 */
	public function testEveryMessageIsDocumented(): void {
		$en = array_keys( $this->getMessages( 'en' ) );
		$qqq = array_keys( $this->getMessages( 'qqq' ) );
		sort( $en );
		sort( $qqq );

		$this->assertSame( $en, $qqq );
	}

	/**
	 * Every message key must carry the extension's prefix, so it cannot
	 * collide with core or another extension.
	 */
	public function testMessageKeysArePrefixed(): void {
		foreach ( array_keys( $this->getMessages( 'en' ) ) as $key ) {
			$this->assertStringStartsWith( 'hidesidebar-', $key );
		}
	}
}
