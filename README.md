# HideSidebar
Hides MediaWiki sidebar from anonymous users

## What anonymous users see

For anonymous users, HideSidebar replaces the whole sidebar with a single "Login" link to Special:UserLogin. The navigation links, any custom sections from MediaWiki:Sidebar, the Tools section and the sidebar's interlanguage links are all removed. Registered users see the sidebar unchanged.

The Tools (`TOOLBOX`) and `LANGUAGES` sections are kept as empty arrays rather than removed, because some skins read them without checking that they exist.

Other extensions can still add entries to these sections if their own `SidebarBeforeOutput` handlers run after HideSidebar's. To keep the sidebar hidden, load HideSidebar after other extensions in LocalSettings.php.

## Skins

The extension changes the sidebar data that skins build their menus from, so the result depends on how each skin uses it:

- **Vector 2022 and Vector legacy**: the main menu shows only the Login link, and the Tools menu has no entries. Vector 2022 builds its language button from the page's language links directly, not from the sidebar, so it may still list other languages.
- **Chameleon**: the navigation menu shows only the Login link, and the Toolbox component is empty.
- **Minerva Neue**: the main menu's navigation group shows only the Login link. Page actions that Minerva takes from the Tools section are not offered. Version 2.1.2 removed the Tools section entirely, which made Minerva fail with a TypeError for anonymous users.

## Testing

See [TESTING.md](TESTING.md).
