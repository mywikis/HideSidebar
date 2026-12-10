<?php

class HideSidebarHooks {

	/**
	 * Replace the sidebar with a single login link for anonymous users.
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
			$bar = [];
			$bar['navigation'][] = [
				'text'   => 'Login',
				'href'   => $url,
				'id'     => 'n-login',
				'active' => '',
			];
		}

		return true;
	}
}
