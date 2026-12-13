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
		// User::isNamed() (MediaWiki 1.39+) is false for both logged-out users
		// and temporary accounts. isAnon() alone would let temporary accounts
		// through.
		if ( method_exists( $user, 'isNamed' ) ) {
			return !$user->isNamed();
		}

		// Releases before 1.39 have no temporary accounts, so every
		// registered user there is a named account.
		return $user->isAnon();
	}
}
