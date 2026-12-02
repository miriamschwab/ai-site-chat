# AI Site Chat WordPress Plugin

A WordPress plugin that adds an AI-powered floating chat widget to your site. Visitors can ask questions and get answers based on your published content, powered by Claude (Anthropic).

## Why

Most AI chat solutions for WordPress are complex, expensive, or require external services to index your content. This plugin takes a simpler approach: it reads your existing WordPress content — posts, pages, custom post types, ACF fields — caches it, and sends it as context to the Anthropic API on each conversation. No embeddings, no vector databases, no external indexing services. Just your content and a language model.

## Features

- **Floating chat widget** with dark mode support
- **Accessible chat panel** — a native, non-modal `<dialog>` that leaves the page usable, with keyboard navigation, Escape to close, and focus returned to the chat button
- **Automatic content indexing** — fetches all published content including custom post types, Elementor content, and ACF fields
- **Smart caching** — 12-hour transient cache, automatically cleared when any post is saved
- **Per-IP rate limiting** with configurable threshold and email alerts to the admin
- **Conversation logging** (on by default, can be turned off) with admin-viewable log page
- **Follow-up prompts** — "Yes please" / "No, thanks" buttons after each response, with configurable Contact and Newsletter CTA links
- **Markdown rendering** in chat responses with clickable links
- **Answers in the visitor's language**, including the closing offer of more help
- **Knows today's date** in the site's timezone, so it can tell past events from upcoming ones
- **Your own widget text** — set the chat button, header and welcome message, or leave them empty to use the defaults in the site's language
- **Post type selector** — choose exactly which content types to include in the AI's context, each with its own per-item character limit so short-form types don't crowd out long-form content
- **Excluded custom fields** — leave presentation-only fields out of the index by name, with `*` wildcards supported
- **Content index stats** — a per-post-type breakdown and the largest individual records, on the settings screen and through the Abilities API
- **Custom instructions** — append your own instructions to the system prompt
- **Privacy policy** content auto-registered with WordPress

## How it works

1. On page load, the widget is injected via `wp_footer` with inline CSS/JS
2. When a visitor asks a question, it hits the REST endpoint at `/wp-json/site-chat/v1/ask`
3. The plugin fetches the cached content index (or builds it on first request)
4. The full index is sent as a system message to Claude Haiku, together with today's date in the site's timezone, with the visitor's question as the user message
5. The AI's answer comes back in a single response and is rendered in the widget with Markdown formatting. If the answer runs out of room before it is finished, the unfinished part is dropped and the visitor is asked for a more focused question, so a cut-off sentence or broken link is never shown

Questions are limited to 500 characters, counted as characters in any language.

Content is capped at 200,000 characters total — a cost and latency choice, not a model limit, since the current index is well inside the context window — and at 1,500 characters per post by default. That per-post cap is set per post type, so a type whose entries are short and numerous can be capped lower. Custom field values have their markup stripped and are capped at 500 characters each.

Use **View Content Index** on the settings page to see the current size, where the characters are going by post type, and which individual records are largest.

## Installation

1. Download or clone this repository
2. Copy the `site-chat` folder into `wp-content/plugins/`
3. Activate the plugin in WordPress
4. Go to **Settings > AI Site Chat** and enter your Anthropic API key
5. The chat widget will appear on your site immediately

You'll need an [Anthropic API key](https://console.anthropic.com/) — the plugin uses Claude Haiku, which is the most cost-effective model for this use case.

## Settings

| Setting | Default | Description |
|---------|---------|-------------|
| API Key | — | Your Anthropic API key |
| Enabled | On | Show/hide the chat widget |
| Rate Limit | 10/hr | Max requests per visitor per hour |
| Post Types | All | Which content types to include |
| Custom Instructions | — | Extra instructions for the AI |
| Logging | On | Store visitor questions and AI answers |
| Contact URL | — | CTA link shown after conversation |
| Newsletter URL | — | CTA link shown after conversation |
| Chat button text | "Ask about this site" | Launcher button label, also its screen-reader name (max 60 characters) |
| Chat header text | "// ask me anything" | Text at the top of the chat panel (max 60) |
| Welcome message | "Ask me anything about this site" | First message when the chat opens (max 200) |

## Changelog

See [CHANGELOG.md](CHANGELOG.md) for release history.

## Requirements

- WordPress 6.0+
- PHP 7.4+
- An Anthropic API key

## License

GPL-2.0-or-later

## WordPress Abilities API

This plugin exposes abilities for the [WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/) (WordPress 6.9+), making it manageable by AI agents via the [MCP Adapter](https://github.com/WordPress/mcp-adapter) plugin.

### Requirements

- WordPress 6.9+
- [MCP Adapter plugin](https://github.com/WordPress/mcp-adapter)

### Available abilities

| Ability | Access | Description |
|---|---|---|
| `site-chat/get-settings` | Always on | Returns all plugin settings. The API key is masked — only the last 4 characters are returned |
| `site-chat/get-context-stats` | Always on | Returns the content index size against the cap, whether it is being truncated, a per-post-type breakdown (items, characters, share, average, active limit), and the largest individual records. Accepts `largest` (0–50, default 10) |
| `site-chat/get-logs` | Always on | Returns recent chat conversations ordered newest first. Accepts `per_page` (1–100, default 20) |
| `site-chat/update-settings` | Always on (destructive) | Updates one or more settings. Pass only the fields you want to change. The API key cannot be changed via this ability. AI tools will ask for confirmation before running. |

**Updatable fields via `update-settings`:** `enabled`, `rate_limit`, `custom_instructions`, `post_type_limits`, `excluded_fields`, `log_enabled`, `contact_url`, `newsletter_url`, `toggle_label`, `header_text`, `welcome_text`
