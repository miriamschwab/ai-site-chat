=== AI Site Chat ===
Contributors: miriamschwab
Tags: ai, chat, chatbot, claude, anthropic
Requires at least: 6.0
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 2.10.2
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Adds an AI-powered floating chat widget. Visitors can ask questions and get answers based on your published content, powered by Claude.

== Description ==

Site Chat indexes your published posts, pages, and custom post types, then uses the Anthropic API (Claude) to answer visitor questions about your site in a floating chat widget.

**Features**

* Floating chat widget — bottom-right, opens on click
* Answers questions based on your actual site content
* Replies in the visitor's language, including the closing offer of more help
* Knows today's date, in your site's timezone, so it can tell past events from upcoming ones
* Your own text for the chat button, the chat header and the welcome message, or the defaults in your site's language
* Supports all public post types (posts, pages, and any custom post types)
* ACF field support — string-valued ACF fields are automatically included as context
* Dark mode — respects both `prefers-color-scheme` and `data-theme="dark"`
* Per-IP rate limiting (configurable)
* Enable/disable toggle
* Custom instructions field — add persona, tone, or topic emphasis
* Responsive — collapses to icon-only on small screens
* Accessibility-friendly — the chat panel is a native dialog that leaves the page usable, with keyboard navigation, Escape to close, and focus that returns to the chat button
* WordPress Abilities API integration — lets AI agents read settings/logs and update settings (requires WordPress 6.9+)

**Requirements**

* An Anthropic API key (get one at [console.anthropic.com](https://console.anthropic.com))

**Third-party service**

This plugin sends your site's published content and visitor questions to the Anthropic API. Please review [Anthropic's privacy policy](https://www.anthropic.com/privacy) and [terms of service](https://www.anthropic.com/legal/consumer-terms) before activating. When conversation logging is enabled (the default), visitor questions and AI answers are stored in your site's database.

**WordPress Abilities API**

This plugin exposes the following abilities for the [WordPress Abilities API](https://developer.wordpress.org/apis/abilities-api/) (WordPress 6.9+), discoverable by AI agents via the [MCP Adapter](https://github.com/WordPress/mcp-adapter) plugin:

* `site-chat/get-settings` — Read-only. Returns all plugin settings, with the API key masked (last 4 characters only).
* `site-chat/get-context-stats` — Read-only. Measures the content index: total characters against the cap, a per-post-type breakdown, and the largest individual records.
* `site-chat/get-logs` — Read-only. Returns recent chat conversations, newest first.
* `site-chat/update-settings` — Updates one or more settings (the API key cannot be changed via this ability). Marked destructive, so compliant AI tools must ask for confirmation before running it.

== Installation ==

1. Upload the `site-chat` folder to `/wp-content/plugins/`.
2. Activate from **Plugins > Installed Plugins**.
3. Go to **Settings > AI Site Chat** and enter your Anthropic API key.
4. Check the **Enable chat widget** box and save.
5. Visit your site — the chat button appears in the bottom-right corner.

== Frequently Asked Questions ==

= Where do I get an Anthropic API key? =

Sign up at [console.anthropic.com](https://console.anthropic.com). Usage is billed per token.

= What content does the plugin index? =

All published posts, pages, and public custom post types. Private posts, drafts, and attachments are excluded. If ACF (Advanced Custom Fields) is active, string-valued ACF fields are included automatically.

= Does the plugin store visitor questions or answers? =

Optionally. When **Log conversations** is enabled in Settings > AI Site Chat, questions and AI answers are stored in your site's database and visible only to admins. Logging is on by default — disable it if you prefer not to store visitor conversations.

= Can I customize what the AI says? =

Yes. Use the **Custom Instructions** field in Settings > AI Site Chat to add persona guidance, tone instructions, or topic emphasis. These are appended to the system prompt.

= What if my site has a lot of content? =

The plugin caps the context sent to the API at 200,000 characters. Content is gathered one post type at a time, newest published first, and anything past the cap is cut off, so on a very large site the oldest items of the last post types are the ones left out.

Three settings help you fit more in: uncheck post types you don't need, set a lower per-item character limit next to any short-form type, and list presentation-only custom fields (embed markup, link labels, layout settings) under Excluded Custom Fields. Use "View Content Index" to see the exact character count before and after. Developers can also use the `site_chat_context_posts_limit`, `site_chat_context_post_content_limit`, `site_chat_excluded_fields` and `site_chat_max_field_chars` filters.

= A visitor got "the answer is too long" or "your question is too long". What does that mean? =

Questions are limited to 500 characters, counted as characters in any language. If an answer runs out of room before it is finished, the plugin removes the unfinished part rather than showing a cut-off sentence or broken link, and asks the visitor to try a more focused question. Each time that happens, one line with the token counts is written to the PHP error log.

= Can I change the chat button, header or welcome text? =

Yes. In **Settings > AI Site Chat**, fill in **Chat button text**, **Chat header text** or **Welcome message**. Leave a field empty to keep the default, which follows your site's language. The button text is also the button's name for screen readers. If your site uses a page cache, clear it after saving so visitors see the new text.

= Can I change the rate limit? =

Yes. The default is 10 requests per IP per hour. Adjust it in **Settings > AI Site Chat**.

= Does this work with Elementor? =

Yes. The widget CSS and JS are output inline via `wp_footer` to bypass CDN caching that can affect enqueued assets on some hosting configurations.

== Screenshots ==

1. The floating chat widget on the frontend.
2. Settings > AI Site Chat — API key, rate limit, and custom instructions.

== Changelog ==

= 2.10.2 - 2026-12-02 =
* Tested with WordPress 7.2.
* The chat panel is now a native HTML dialog element. It still opens beside the page without blocking it, and Escape, the close button and clicking outside all close it as before.

= 2.10.1 - 2026-11-21 =
* Fixed: when an AI agent turned the chat widget or conversation logging off through the Update Settings ability and sent "false" as text, the setting was switched on instead. Both settings now read "false" as off.

= 2.10.0 - 2026-11-16 =
* Added: three settings for the chat's own text: the chat button, the header at the top of the chat panel, and the welcome message. Leave a field empty to keep the default, which follows your site's language. The button text is also the button's name for screen readers, so the two can't drift apart.
* Added: the chat now knows today's date, in your site's timezone, so it can tell past events from upcoming ones. Before, it had no way to know whether a date in your content had already happened.

= 2.9.3 - 2026-11-08 =
* Fixed: when the site replied with an error page instead of an answer, for example while a plugin update is being installed, the chat said "Network error", which blamed the visitor's connection. It now says the site couldn't answer just now and to try again in a moment. A real connection failure gets its own message.

= 2.9.2 - 2026-11-08 =
* Fixed: a long answer could stop part-way, sometimes in the middle of a link, and be shown as if it were finished. Answers now have about four times the room, since the model's thinking and its answer share one limit. If an answer still runs out of room, the unfinished part is removed and the visitor is asked to try a more focused question.
* Changed: when someone asks for everything on a broad topic, the chat now answers with the most relevant handful of items and points to the rest of the site, instead of trying to cover all of it and running out of room.
* Changed: the closing "anything else?" line is now in the visitor's language. Before, it was always in English, even under an answer in Italian.
* Fixed: questions near the 500-character limit could be rejected with "Invalid parameter(s): question" if they contained accented letters or a non-Latin script, because the server counted bytes instead of characters. Hebrew questions were effectively limited to about 250 characters. The server now counts characters, the same way the input box does, and a question that is too long gets a plain-language message.

= 2.9.1 - 2026-10-17 =
* Fixed: answers could include a link to a site other than this one, which the plugin's own instructions rule out. The model is now set to think harder before it replies, which is what it needed in order to keep to the rule. Answers to questions that need real thought take a couple of seconds longer; short ones are unchanged.

= 2.9.0 - 2026-10-17 =
* Changed: answers now come from Claude Haiku 5.5, replacing Haiku 4.5. It sticks more closely to the rules the plugin gives it — link to the exact post, never to an outside site — and costs roughly eight times less per question.
* Added: if the model declines a question, the widget now says so in a sentence instead of showing "Unexpected response from AI service."

= 2.8.1 - 2026-10-10 =
* Fixed: the chat launcher button's accessible name ("Open site chat") didn't match its visible text ("Ask about this site"), which fails WCAG 2.5.3 Label in Name. Both now use the same string, so screen-reader and voice-control users get the name they see.
* Changed: tested up to WordPress 7.1. The settings screen is now named correctly throughout this readme (Settings > AI Site Chat).

= 2.8.0 - 2026-09-14 =
* Added: "View Content Index" now shows a breakdown table — characters, share of the total, average and current limit per post type — plus the five largest individual records. Finding what is consuming the budget no longer means reading the whole index.
* Added: `site-chat/get-context-stats` ability, so an AI agent or a scheduled routine can read the index size, the per-type breakdown and the biggest records without opening wp-admin.

= 2.7.1 - 2026-09-14 =
* Fixed: The per-post-type character boxes rejected the values they shipped with. The number inputs used a step of 50 starting from 1, so the 1,500 default — and any round number — failed browser validation and blocked the whole settings form from saving.

= 2.7.0 - 2026-09-14 =
* Added: Per-post-type character limits. Each indexed post type now has its own "chars max" box on the settings page, so short-form types like changelog entries can be capped well below the 1,500-character default and leave more budget for long-form content.
* Added: Excluded Custom Fields setting. List custom field names to leave out of the context index, one per line, with `*` wildcards supported (`media_*`, `*_eyebrow`).
* Fixed: Custom field values were indexed with their markup intact, so embed code — including the full contents of `<script>` blocks — was being sent to the API as prompt text. Markup is now stripped from every indexed field, and each field is capped at 500 characters.
* Added: Filters `site_chat_context_post_content_limit`, `site_chat_excluded_fields` and `site_chat_max_field_chars`.
* Added: `post_type_limits` and `excluded_fields` are readable and writable through the Abilities API.
* Fixed: Changing which post types are indexed had no effect until the 12-hour content cache expired. The cache is now cleared as soon as any indexing setting is saved.

= 2.6.1 - 2026-08-28 =
* Added: Chat log answers now render their Markdown — bold, italics, inline code, links, headings, lists, blockquotes and rules — instead of showing raw syntax, matching how visitors saw the answer in the chat widget. Collapsed previews show clean plain text.

= 2.6.0 - 2026-08-28 =
* Added: Chat log entries now expand to their full text. Each question and answer shows a short preview with a "Show full text" toggle that reveals the complete conversation, line breaks and all.
* Fixed: Answers were cut off at 300 characters in the log table with no way to read the rest.
* Changed: Raised the log storage limits so long conversations are kept in full — questions to 2,000 characters and answers to 10,000 (previously 1,000 and 5,000).

= 2.5.8 - 2026-08-10 =
* Changed: Shortened the Abilities API settings description to a plain summary of what's readable and writable.

= 2.5.7 - 2026-08-05 =
* Hardening: all chat-widget output is now explicitly escaped, and the conversation-log database queries are safely prepared. WordPress coding-standards cleanup. No changes to behavior.

= 2.5.6 - 2026-07-23 =
* Fixed: Raw Markdown appearing in chat answers. A link wrapped in bold (`**[title](url)**`) rendered its Markdown source as literal text, because bold content was inserted as plain text instead of being parsed. Bold, italic and link text are now rendered recursively.
* Added: Markdown headings, numbered lists, nested lists, italics, inline code, blockquotes and horizontal rules are now rendered instead of appearing as raw Markdown.
* Changed: System prompt now asks for lighter formatting — no headings, tables or code blocks — since answers appear in a narrow chat bubble.

= 2.5.5 - 2026-07-15 =
* Fixed: Chat no longer returns "Invalid request" on CDN/full-page-cached sites. The request nonce was baked into cached HTML that edge caches hold for days, but WordPress nonces expire in 12-24 hours, so the stale nonce failed verification. Removed the nonce entirely — this is a public, read-only, unauthenticated endpoint where a nonce adds no CSRF protection; the IP rate limiter remains the abuse defence.

= 2.5.4 =
* Fixed: `site-chat/get-settings` ability now declares an empty `input_schema`. Its absence caused MCP clients' ability-introspection calls to fail with a schema-validation error before the ability could ever be invoked (execution itself was unaffected).

= 2.5.3 =
* Changed: `site-chat/update-settings` ability now always registered (no opt-in checkbox required) and marked `destructive: true`, so compliant AI tools must prompt for confirmation before running it.
* Removed: "Enable write abilities" checkbox and `site_chat_write_abilities` option.

= 2.5.2 - 2026-06-01 =
* Fixed: `$input = null` default in abilities execute callbacks for PHP 8 compatibility.

= 2.5.1 =
* Fixed: `meta.mcp.public` key in abilities registration.

= 2.5.0 =
* Added: WordPress Abilities API integration (`site-chat/get-settings`, `site-chat/get-logs`, `site-chat/update-settings`).
* Added: "Enable write abilities" checkbox in settings.

= 2.4.0 - 2026-05-31 =
* Fixed: "Cookie check failed" error shown to logged-in users when the page cache serves a stale nonce — nonce now uses a custom action and is sent in the request body instead of the X-WP-Nonce header, bypassing WordPress cookie authentication entirely.

= 2.3.0 - 2026-05-21 =
* Added: Content index caching — site content is cached for 12 hours so database queries run once per cache period rather than on every chat request.
* Added: Cache is automatically cleared whenever a post is saved or published, so new content is available immediately without waiting for the cache to expire.

= 2.2.0 =
* Fixed: AI response scroll now correctly shows the top of the response — replaced `scrollIntoView` (unreliable inside a `position:fixed` widget) with a direct `offsetTop` calculation.
* Changed: Dark mode panel background lightened to `#242424` and border opacity increased, so the panel is visible against dark-background sites.

= 2.1.0 =
* Fixed: "Yes please" / "No, thanks" follow-up buttons no longer collapse the chat panel (click event was bubbling to the document close handler after the button was removed from the DOM).
* Fixed: "Yes please" no longer sends a bare "Yes please" string to the AI. It now shows a local "Sure! What else would you like to know?" message and focuses the input instead.
* Fixed: Conversation logging now works even if the plugin was updated without a full deactivate/reactivate cycle. The log table is created lazily on first admin page load if missing.
* Changed: AI responses now scroll to show the top of the response rather than the bottom, so users can read from the beginning of long answers.
* Added: Privacy policy content registered via `wp_add_privacy_policy_content()` — the built-in WordPress privacy policy generator now includes an AI Site Chat disclosure.
* Added: "View Chat Log" link added directly in the Log conversations settings row (in addition to the existing link at the top of the settings page).

= 2.0.0 =
* Added: Visitor Q&A logging — questions and answers are stored in a custom database table (`{prefix}site_chat_log`) and viewable under Settings > AI Site Chat > Chat Log. Enable/disable in settings.
* Added: Rate limit alert email — when an IP hits the rate limit, the site admin receives a one-time-per-IP-per-hour notification email.
* Added: Follow-up prompt — after every AI response, the widget offers "Yes please" / "No, thanks" buttons. "Yes please" sends a follow-up question; "No, thanks" shows Contact and Newsletter CTA links (configurable in settings).
* Added: Contact URL and Newsletter URL fields in settings for the follow-up CTA links.
* Changed: All display names updated to "AI Site Chat" (plugin name, Settings menu, admin page titles).
* Changed: DB table created on activation via `register_activation_hook` and `dbDelta()`.

= 1.9.0 =
* Added: Markdown rendering in chat responses — bold text, bullet lists, and links are now formatted properly.
* Changed: System prompt now explicitly instructs the AI to link to the specific post URL (not a general archive page) using Markdown link syntax.

= 1.8.0 =
* Changed: Context limit increased from 80,000 to 200,000 characters (Haiku supports a 200K token window).
* Changed: Per-post content capped at 1,500 characters so no single post consumes the entire context budget.

= 1.7.0 =
* Added: Post type selector in settings — choose exactly which content types the AI indexes. Framework types (Elementor templates, ACF config, etc.) are excluded by default.

= 1.6.0 =
* Added: Debug tool in Settings > Site Chat to inspect the exact content index being sent to the AI.
* Changed: Post type discovery now uses show_ui instead of public, to catch CPTs that are admin-visible but not publicly queryable.

= 1.5.0 =
* Added: Elementor content extraction — text stored in Elementor widget data is included when richer than post_content.
* Fixed: ACF flat arrays (multi-select, checkbox fields) are now included in context alongside plain string fields.

= 1.4.0 =
* Changed: AI now prefers internal site URLs over external links when answering questions.

= 1.3.0 =
* Added: URLs in AI responses are now rendered as clickable links (open in new tab).
* Changed: Welcome message is now generic ("Ask me anything about this site") rather than using the site name.

= 1.2.0 =
* Fixed: Nonce verification now uses the `wp_rest` action and `X-WP-Nonce` header — the WordPress standard for REST API requests. The previous approach failed for logged-in users.
* Added: Settings link in the Plugins list page.

= 1.1.0 =
* Added: Custom Instructions field for persona and tone customization.
* Added: Automatic indexing of all public post types (no hardcoded types required).
* Added: Generic ACF support — all string-valued fields included automatically.
* Added: `prefers-color-scheme: dark` support alongside `data-theme="dark"`.
* Added: 80,000-character context cap to prevent oversized API payloads.
* Added: Anthropic API error response handling (distinct from network errors).
* Added: Internationalization — all user-facing strings wrapped for translation.
* Added: `uninstall.php` — cleans up all options and transients on deletion.
* Changed: System prompt now uses site name and description from WordPress settings.
* Changed: Welcome message now includes the site name dynamically.
* Fixed: Removed redundant `is_admin()` check inside `wp_footer` hook.
* Fixed: Removed `apply_filters('the_content')` call outside the loop.
* Fixed: Plugin header now includes all required fields (URI, License, Text Domain, PHP/WP version requirements).
* Fixed: API key length-limited on save.

= 1.0.0 =
* Initial release.

== Upgrade Notice ==

= 2.10.1 =
Fixes AI agents switching the chat widget or logging on when they meant to turn it off.

= 2.10.0 =
Adds settings for the chat button, header and welcome text, and the chat now knows today's date so it can tell past events from upcoming ones.

= 2.9.2 =
Fixes long answers being cut off mid-sentence, and non-English questions near the 500-character limit being rejected. Recommended update.

= 2.5.5 =
Fixes the "Invalid request" chat error on sites behind a CDN or full-page cache. Recommended update.

= 2.3.0 =
Adds content caching — reduces database load significantly. Cache is cleared automatically on post save.

= 2.2.0 =
Fixes AI response scroll position and improves panel visibility in dark mode.

= 2.1.0 =
Fixes follow-up button behavior, conversation logging reliability, and scroll position on long AI responses.

= 2.0.0 =
Adds Q&A logging, rate limit email alerts, and follow-up CTAs. Deactivate and delete the old version before installing — the activation hook must run to create the log database table.

= 1.4.0 =
AI now prefers linking to site pages over external URLs.

= 1.3.0 =
Clickable links in AI responses, generic welcome message.

= 1.2.0 =
Fixes "Invalid request" error for logged-in users. Recommended update.

= 1.1.0 =
Adds custom instructions, generic post type support, dark mode media query, and uninstall cleanup. No breaking changes.

= 1.0.0 =
Initial release.
