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
		$this->assertMatchesRegularExpression(
			'/^\d+\.\d+\.\d+$/',
			$manifest['version'] ?? '',
			'version must be a MAJOR.MINOR.PATCH string'
		);
	}

	/**
	 * The extension works by handling SidebarBeforeOutput, which runs every
	 * time the sidebar is output. SkinBuildSidebar, which it used to handle,
	 * runs before the sidebar cache, so its changes can be served to the
	 * wrong audience when $wgEnableSidebarCache is on.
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
			$this->assertMatchesRegularExpression(
				'/^\s*class\s+' . preg_quote( $class, '/' ) . '\b/m',
				file_get_contents( $file ),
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
	 * Sidebar caching must stay off: a cached sidebar built for a logged-in
	 * user could otherwise be served to anonymous users, or the other way
	 * round.
	 */
	public function testSidebarCacheIsDisabledByDefault(): void {
		$manifest = $this->getManifest();

		$this->assertArrayHasKey( 'EnableSidebarCache', $manifest['config'] );
		$this->assertFalse( $manifest['config']['EnableSidebarCache']['value'] );
	}
}
