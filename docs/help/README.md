# Pulse Help

- [English](en/index.md)
- [Deutsch](de/index.md)
- [Français](fr/index.md)
- [Italiano](it/index.md)

Read these files directly in any Markdown viewer. The offline tree includes every audience, including administrators. Serve only the application's public directory.

## Editing the manual

A chapter is a folder with an index.md overview. An article is a Markdown file. Start each file with one level-one title and a blank line. Use the same lowercase names across languages. Use letters, digits, underscores and hyphens, beginning with a letter. Keep index.md and README.md reserved. Avoid a file and directory with the same base name.

The path relative to the language directory gives the topic ID. For example, profile/security/index.md becomes profile/security. Link between articles with ordinary relative Markdown paths, including index.md for a chapter. The online reader resolves these paths against its permitted articles. Other files and paths outside the language directory are unavailable.

When adding an article, add a relative link in the parent index for offline readers. The online reader discovers articles automatically. A line containing `<!-- chapters -->` marks the start of the offline contents list. A line containing `<!-- related -->` starts the optional related links list. Pulse replaces both lists with authorized navigation. Use related links for topics with different audiences.

## Visitor help

The help browser requires sign-in. Guest pages embed one fixed article from the page mapping. Login shows sign-in instructions. Registration and invitation pages show registration guidance. Portal and safety pages use embedded articles even for signed-in visitors.

Use the `contextOnly` list in help.json for instructions that belong exclusively to a visitor page. Leave these out of offline chapter lists and related links. The reader excludes them from search, chapter lists and adjacent topics. Access permissions still apply.

## Configuration

[help.json](help.json) sets the default and supported languages, root permission, access exceptions, preferred order and search aliases. Top-level chapters may override the root default. A nested permission adds a requirement to those inherited from its ancestors. Unknown permissions deny access. Unlisted entries follow the preferred siblings alphabetically. Missing translations fall back to the default language.

[Pulse mappings](../../config/help.json) associate pages and tabs with topics and retain earlier links. The host supplies permission checks through pulse_help_library. The reader needs no Pulse account information.

To add a language, translate a copy of the English folder and include its code in help.json. Copy an existing PHP catalog under app/Lang, set its native name in _language.name and translate the interface. Pulse discovers installed catalogs automatically.
