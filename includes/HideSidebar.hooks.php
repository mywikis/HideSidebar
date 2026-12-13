<?php

class HideSidebarHooks {

	/**
	 * Replace the sidebar with a single login link for logged-out users
	 * and temporary accounts.
	 *
	 * Handler for the SidebarBeforeOutput hook.
	 *
	 * @param Skin $skin
	 * @param array &$bar
	 * @return bool
	 */
	public static function efHideSidebar( $skin, &$bar ) {
		if ( self::shouldHideSidebar( $skin->getUser() ) ) {
			// "Userlogin" is the canonical special page name. Other spellings
			// still resolve, but make MediaWiki log a case-mismatch warning.
			$url = SpecialPage::getTitleFor( 'Userlogin' )->getLocalUrl();
			$bar = [];
			$bar['navigation'][] = [
				'text'   => $skin->msg( 'hidesidebar-login' )->text(),
				'href'   => $url,
				'id'     => 'n-login',
				'active' => '',
			];
		}

		return true;
	}

	/**
	 * Whether the sidebar must be hidden from the given user: true for
	 * logged-out users and for temporary accounts, false for named accounts.
	 *
	 * @param User $user
	 * @return bool
	 */
	private static function shouldHideSidebar( $user ): bool {
		// User::isNamed() is false for both logged-out users and temporary
		// accounts. isAnon() would let temporary accounts through.
		return !$user->isNamed();
	}
}
