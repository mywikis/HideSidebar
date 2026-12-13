<?php

class HideSidebarHooks {

	/**
	 * Sidebar sections that core fills in itself, outside MediaWiki:Sidebar.
	 *
	 * Core adds these to the sidebar just before SidebarBeforeOutput runs.
	 * They are kept for anonymous users, as they were when the extension
	 * used the SkinBuildSidebar hook (2.1.1 and earlier), which ran before
	 * core added them. Skins also rely on them: Minerva Neue passes
	 * $sidebar['TOOLBOX'] to an array-typed parameter, so a sidebar without
	 * it causes a fatal TypeError on every article viewed while logged out.
	 */
	private const CORE_SECTIONS = [ 'TOOLBOX', 'LANGUAGES' ];

	/**
	 * Replace the wiki's own sidebar links with a single login link for
	 * anonymous users, keeping the Tools and Languages sections.
	 *
	 * Handler for the SidebarBeforeOutput hook.
	 *
	 * @param Skin $skin
	 * @param array &$bar
	 * @return bool
	 */
	public static function efHideSidebar( $skin, &$bar ) {
		// Hide sidebar for anonymous users
		if ( $skin->getUser()->isAnon() ) {
			// "Userlogin" is the canonical special page name. Other spellings
			// still resolve, but make MediaWiki log a case-mismatch warning.
			$url = SpecialPage::getTitleFor( 'Userlogin' )->getLocalUrl();
			$hidden = [];
			$hidden['navigation'][] = [
				'text'   => 'Login',
				'href'   => $url,
				'id'     => 'n-login',
				'active' => '',
			];
			foreach ( self::CORE_SECTIONS as $section ) {
				if ( array_key_exists( $section, $bar ) ) {
					$hidden[$section] = $bar[$section];
				}
			}
			$bar = $hidden;
		}

		return true;
	}
}
