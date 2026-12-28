# Pulse Help

- [English](en/README.md)
- [Deutsch](de/README.md)
- [Français](fr/README.md)
- [Italiano](it/README.md)

The offline distribution contains all audiences. Serve only the application's public directory. Never expose this directory or its manifest through the web server.

## Authoring

Edit a UTF-8 Markdown file in each language. Start with one level-one heading for the title, then a blank line and the article. Keep file names stable. Register the chapter once in [help.json](help.json). Update the offline indexes alongside it. No PHP edit is needed to add articles.

## Manifest

- The ordered categories are readable root articles. Each requires an access name. Each nested topics array holds ordered children. Navigation visits parents before children.
- Give each topic a unique, language-independent id starting with a letter. The default file is the id plus .md. An optional file value can point to a relative Markdown file within each language directory.
- A child inherits every ancestor restriction. Its optional access adds another requirement. Pulse recognizes public, authenticated, administrator and superuser. Unknown permissions deny access.
- Related entries refer to topic IDs. Use these for cross-links so the reader can omit unauthorized targets. Keywords are optional search aliases shared across languages.
- Contexts map a host view to a default topic and optional tab IDs. They never grant access. A direct link such as /help?topic=profile uses the same server-side checks as the panel.
- Languages lists the supported locales. Missing translations fall back to defaultLanguage. If neither source is available, the branch is omitted.

## Integrating the reader

HelpLibrary takes a directory, locale and a callback from a permission name to a boolean. Pulse supplies this callback in pulse_help_library. Context returns the allowed targets for one view. Page returns the filtered tree, article, ancestors, navigation, related links and ranked results. The controller renders the body with MarkdownRenderer. The heading helper and browser templates adapt these pieces to Pulse.

An offline publisher can traverse the children returned by Page for its intended audience. Export only those articles and rewrite links to local files. Keep restricted exports separate from public output.
