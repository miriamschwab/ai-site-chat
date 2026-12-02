# Changelog

## 2.10.2 — 2026-12-02

- Tested with WordPress 7.2.
- The chat panel is now a native `<dialog>` element, opened non-modally, so it still sits beside the page without blocking it. Escape, the close button and clicking outside all close it as before, and focus returns to the chat button.

## 2.10.1 — 2026-11-21

- Fixed: `site-chat/update-settings` stored `enabled` and `log_enabled` with a `(bool)` cast, so the string `"false"`, which agents often send, switched the widget or logging on. Both now go through `rest_sanitize_boolean()`. WordPress 7.2 sanitizes ability input before the callback runs, so it already converts the string there; on WordPress 6.9–7.1 the raw value reached the callback.

## 2.10.0 — 2026-11-16

- Added: settings for the chat button text (`site_chat_toggle_label`, max 60 characters), the chat panel header (`site_chat_header_text`, max 60) and the welcome message (`site_chat_welcome_text`, max 200), under Settings > AI Site Chat. An empty value falls back to the translated default, which is never stored, so untouched sites keep following their translation. The button's visible label and its `aria-label` still render from one value (WCAG 2.5.3). All three are readable through `site-chat/get-settings`, writable through `site-chat/update-settings`, and removed on uninstall. Suggested by a user.
- Added: the system prompt now carries today's date in the site's timezone (`wp_timezone()`), with an instruction to treat earlier dates as past and later ones as upcoming. It is built per request in the REST handler, so page caching cannot make it stale. Suggested by a user.
- Fixed: the welcome message was passed through `esc_js()` twice, which would have shown a backslash before any apostrophe in a translation of it.

## 2.9.3 — 2026-11-08

- Fixed: the widget showed "Network error. Please try again." for any reply it couldn't parse as JSON, because a failed `res.json()` fell into the same `catch` as a failed `fetch()`. Seen on live right after installing 2.9.2: WordPress's maintenance-mode page during the update. Unparseable replies now get "The site couldn't answer just now. It may be updating or busy. Please try again in a moment.", a rejected `fetch()` gets "Couldn't connect to the site. Check your internet connection and try again.", and a 200 reply without an `answer` falls through to the generic message rather than rendering `undefined`. Both strings are translatable.

## 2.9.2 — 2026-11-08

- Fixed: an answer that hit `max_tokens` was shown to the visitor as complete. On Haiku 5.5 thinking and answer text share `max_tokens`, and at 2048 a long Italian answer stopped mid-link. `max_tokens` is now 8192 (still non-streaming, well under the ~16K point where streaming is needed), and the request timeout is 60s, up from 45s.
- Added: `stop_reason: "max_tokens"` is handled. The unfinished last line is dropped (plus a dangling line ending in a colon), and a translatable note asks the visitor to try a more focused question. If nothing complete remains, the note alone is returned. Each occurrence writes one line to the PHP error log with output and thinking token counts, and no question text.
- Changed: the system prompt now tells the model to answer "everything about X" questions with the most relevant items (about six at most), one sentence and a link each, and to say there is more on the site. Without it, a broad Italian enumeration request spent all 8,192 output tokens on thinking in 2 of 2 runs and returned no text.
- Changed: the closing-line rule no longer requires the exact English sentence. The model answers in the visitor's language and closes with an offer of further help in that language. English answers still end with exactly "Can I help you with anything else?". Nothing in the plugin parses that sentence.
- Docs: readme.txt and README.md now say the chat replies in the visitor's language, and readme.txt has a FAQ entry for the two new "too long" messages and a 2.9.2 upgrade notice.
- Maintenance: CI pins semgrep to 1.183.0 (`security-audit.yml`), matching the local audit toolchain.
- Fixed: the `question` parameter's validator used `strlen()` (bytes) against a limit of 500, while the input's `maxlength="500"` counts characters. Any multibyte character made a 500-character question exceed 500 bytes, so it failed validation and the visitor saw WordPress's raw "Invalid parameter(s): question". A Hebrew question hit this at ~250 characters. The limit is now `SITE_CHAT_MAX_QUESTION_CHARS` (500), used by both the input and the server, and checked with `mb_strlen()` in the handler, before the rate limiter, so an over-long question returns a translatable 400 message and does not use up a request.

## 2.9.1 — 2026-10-17

- Fixed: `output_config.effort` raised from `low` to `high`. At `low`, Haiku 5.5 did no thinking at all on the questions sampled (`thinking_tokens: 0` every time) and broke the system prompt's "never link to external sites" rule on 6 of 8 runs, linking to the plugin's own GitHub repository. At `high` the rule held on 10 of 10 runs, with the closing sentence intact on all of them. Haiku 4.5 did not break this rule, so it was a regression introduced by the 2.9.0 model move rather than a long-standing bug.
- Cost of that change is about 2.7%, roughly $0.06/year at current volume: input is ~51,300 tokens per question against 217 output tokens at `low` and 498 at `high`, so about 98% of the spend is the content index being sent, which effort does not affect. Latency on a substantive answer roughly doubles, from about 2.4s to about 5.2s. Trivial questions are unaffected, because the model still skips thinking on them even at `high`.

## 2.9.0 — 2026-10-17

- Changed: the model is now Claude Haiku 5.5 (`claude-haiku-5-5`), replacing Haiku 4.5. Better instruction following, which is what this plugin leans on most — its system prompt is almost entirely rules about exact URLs, no external links and the fixed closing line — and about eight times cheaper per question ($0.10/$0.50 per MTok against $1/$5, offset by a tokenizer that counts the same text as ~30% more tokens).
- Changed: the answer is now read by walking `content` for blocks of `type: "text"` rather than taking `content[0]['text']`. Haiku 5.5 runs adaptive thinking by default, so a reply can open with one or more `thinking` blocks; the old positional read would have found no `text` key and failed every request with "Unexpected response from AI service." while the API returned 200.
- Changed: `max_tokens` 512 → 2048 and `output_config.effort` set explicitly to `low`. Thinking counts against `max_tokens`, so the old cap could be consumed before any answer text was produced. The request timeout went 30s → 45s to cover a slower thinking turn.
- Added: `stop_reason: "refusal"` is handled before `content` is read, returning a short message to the visitor. The safety classifiers that produce it are new for code coming from Haiku 4.5, and there is no server-side fallback for this model.

## 2.8.1 — 2026-10-10

- Fixed: the launcher button `#sc-toggle` had `aria-label="Open site chat"` while its visible text read "Ask about this site" — axe/Lighthouse `label-content-name-mismatch`, WCAG 2.5.3. Both now render from one translated string. The `aria-label` is kept (rather than removed) because the visible span is `display: none` at ≤420px, where the button is icon-only and would otherwise have no name. Open/closed state stays on `aria-expanded`.
- Docs: readme.txt now says tested up to WordPress 7.1, and its settings path reads Settings > AI Site Chat. README.md now says logging is on by default (it always was in code) and no longer says answers are streamed, because they come back as a single response.

## 2.8.0 — 2026-09-14

- Added: `site_chat_get_context_stats()` plus the `site-chat/get-context-stats` ability — total characters against the cap, a `truncated` flag, record count and average, a per-post-type breakdown (items, characters, share, average, active limit), and the largest individual records.
- Added: the "View Content Index" debug screen renders that breakdown as a table, with the five largest records listed beneath it.
- Changed: the context builder is split into `site_chat_build_context_records()` (produces per-record text plus metadata) and `site_chat_get_context()` (caches the assembled string). The stats reporter measures the same records the AI receives and assembles them the same way, separators included, so the reported total cannot drift from the real one — a second measuring implementation would have.

## 2.7.1 — 2026-09-14

- Fixed: The per-post-type character inputs were `min="1" step="50"`, making the valid values 1, 51, 101 … 1451, 1501. The 1,500 default that the fields render with was itself invalid, so the browser blocked submission of the entire settings form with "the two nearest valid values are 1451 and 1501". Changed to `step="1"`. Any arbitrary limit is a legitimate value here, so there was never a reason to quantise the input.

## 2.7.0 — 2026-09-14

- Added: Per-post-type content character limits, editable per type on the settings page and filterable via `site_chat_context_post_content_limit`. Short-form post types (changelog entries, release notes) can now be capped well below the 1,500-character default so they stop crowding out long-form content.
- Added: Excluded Custom Fields setting plus the `site_chat_excluded_fields` filter. Newline-separated field name patterns, case-insensitive, `*` wildcard supported at either end.
- Fixed: ACF field values went into the context index with markup intact. `Media Embed`-style fields carrying iframe HTML — and in one case the entire minified `wp-embed.min.js` source inside a `<script>` block — were being sent to the Anthropic API as prompt text on every request. Field values now pass through `wp_strip_all_tags()` (which drops script and style *contents*, not just their tags), get their whitespace collapsed, and are capped at `SITE_CHAT_MAX_FIELD_CHARS` (500), filterable via `site_chat_max_field_chars`.
- Added: `post_type_limits` and `excluded_fields` exposed through `site-chat/get-settings` and `site-chat/update-settings`.
- Added: `SITE_CHAT_MAX_FIELD_CHARS` constant.
- Fixed: The context cache was only invalidated on `save_post` and deactivation, so changing `site_chat_post_types` (pre-existing) or either new option left the stale index in place for up to 12 hours — which reads as the setting having no effect. `update_option_*` / `add_option_*` hooks now clear it for all three.

## 2.6.1 — 2026-08-28

- Added: Chat log answers now render their Markdown — bold, italics, inline code, links, headings, lists, blockquotes and rules — instead of showing raw syntax, matching how visitors saw the answer in the chat widget. Collapsed previews show clean plain text.

## 2.6.0 — 2026-08-28

- Added: Chat log entries now expand to their full text. Each question and answer shows a short preview with a "Show full text" toggle that reveals the complete conversation, line breaks and all.
- Fixed: Answers were cut off at 300 characters in the log table with no way to read the rest.
- Changed: Raised the log storage limits so long conversations are kept in full — questions to 2,000 characters and answers to 10,000 (previously 1,000 and 5,000).

## 2.5.8 — 2026-08-10

- Changed: Shortened the Abilities API settings description to a plain summary of what's readable and writable.

## 2.5.7 — 2026-08-05

- Hardening: all chat-widget output is now explicitly escaped, and the conversation-log database queries are safely prepared. WordPress coding-standards cleanup. No changes to behavior.

## 2.5.6 — 2026-07-23

- Fixed: Raw Markdown appearing in chat answers. A link wrapped in bold (`**[title](url)**`) rendered its Markdown source as literal text, because bold content was inserted as plain text instead of being parsed. Bold, italic and link text are now rendered recursively.
- Added: Markdown headings, numbered lists, nested lists, italics, inline code, blockquotes and horizontal rules are now rendered instead of appearing as raw Markdown.
- Changed: System prompt now asks for lighter formatting — no headings, tables or code blocks — since answers appear in a narrow chat bubble.

## 2.5.5 — 2026-07-15

- Fixed: Chat no longer returns "Invalid request" on CDN/full-page-cached sites. The request nonce was baked into cached HTML that edge caches hold for days, but WordPress nonces expire in 12-24 hours, so the stale nonce failed verification. Removed the nonce entirely — this is a public, read-only, unauthenticated endpoint where a nonce adds no CSRF protection; the IP rate limiter remains the abuse defence.

## 2.5.4

- Fixed: `site-chat/get-settings` ability now declares an empty `input_schema`. Its absence caused MCP clients' ability-introspection calls to fail with a schema-validation error before the ability could ever be invoked (execution itself was unaffected).

## 2.5.3

- Changed: `site-chat/update-settings` ability now always registered (no opt-in checkbox required) and marked `destructive: true`, so compliant AI tools must prompt for confirmation before running it.
- Removed: "Enable write abilities" checkbox and `site_chat_write_abilities` option.

## 2.5.2 — 2026-06-01

- Fixed: `$input = null` default in abilities execute callbacks for PHP 8 compatibility.

## 2.5.1

- Fixed: `meta.mcp.public` key in abilities registration.

## 2.5.0

- Added: WordPress Abilities API integration (`site-chat/get-settings`, `site-chat/get-logs`, `site-chat/update-settings`).
- Added: "Enable write abilities" checkbox in settings.

## 2.4.0 — 2026-05-31

- Fixed: "Cookie check failed" error shown to logged-in users when the page cache serves a stale nonce — nonce now uses a custom action and is sent in the request body instead of the X-WP-Nonce header, bypassing WordPress cookie authentication entirely.

## 2.3.0 — 2026-05-21

- Added: Content index caching — site content is cached for 12 hours so database queries run once per cache period rather than on every chat request.
- Added: Cache is automatically cleared whenever a post is saved or published, so new content is available immediately without waiting for the cache to expire.

## 2.2.0

- Fixed: AI response scroll now correctly shows the top of the response — replaced `scrollIntoView` (unreliable inside a `position:fixed` widget) with a direct `offsetTop` calculation.
- Changed: Dark mode panel background lightened to `#242424` and border opacity increased, so the panel is visible against dark-background sites.

## 2.1.0

- Fixed: "Yes please" / "No, thanks" follow-up buttons no longer collapse the chat panel (click event was bubbling to the document close handler after the button was removed from the DOM).
- Fixed: "Yes please" no longer sends a bare "Yes please" string to the AI. It now shows a local "Sure! What else would you like to know?" message and focuses the input instead.
- Fixed: Conversation logging now works even if the plugin was updated without a full deactivate/reactivate cycle. The log table is created lazily on first admin page load if missing.
- Changed: AI responses now scroll to show the top of the response rather than the bottom, so users can read from the beginning of long answers.
- Added: Privacy policy content registered via `wp_add_privacy_policy_content()` — the built-in WordPress privacy policy generator now includes an AI Site Chat disclosure.
- Added: "View Chat Log" link added directly in the Log conversations settings row (in addition to the existing link at the top of the settings page).

## 2.0.0

- Added: Visitor Q&A logging — questions and answers are stored in a custom database table (`{prefix}site_chat_log`) and viewable under Settings > AI Site Chat > Chat Log. Enable/disable in settings.
- Added: Rate limit alert email — when an IP hits the rate limit, the site admin receives a one-time-per-IP-per-hour notification email.
- Added: Follow-up prompt — after every AI response, the widget offers "Yes please" / "No, thanks" buttons. "Yes please" sends a follow-up question; "No, thanks" shows Contact and Newsletter CTA links (configurable in settings).
- Added: Contact URL and Newsletter URL fields in settings for the follow-up CTA links.
- Changed: All display names updated to "AI Site Chat" (plugin name, Settings menu, admin page titles).
- Changed: DB table created on activation via `register_activation_hook` and `dbDelta()`.

## 1.9.0

- Added: Markdown rendering in chat responses — bold text, bullet lists, and links are now formatted properly.
- Changed: System prompt now explicitly instructs the AI to link to the specific post URL (not a general archive page) using Markdown link syntax.

## 1.8.0

- Changed: Context limit increased from 80,000 to 200,000 characters (Haiku supports a 200K token window).
- Changed: Per-post content capped at 1,500 characters so no single post consumes the entire context budget.

## 1.7.0

- Added: Post type selector in settings — choose exactly which content types the AI indexes. Framework types (Elementor templates, ACF config, etc.) are excluded by default.

## 1.6.0

- Added: Debug tool in Settings > Site Chat to inspect the exact content index being sent to the AI.
- Changed: Post type discovery now uses `show_ui` instead of `public`, to catch CPTs that are admin-visible but not publicly queryable.

## 1.5.0

- Added: Elementor content extraction — text stored in Elementor widget data is included when richer than post_content.
- Fixed: ACF flat arrays (multi-select, checkbox fields) are now included in context alongside plain string fields.

## 1.4.0

- Changed: AI now prefers internal site URLs over external links when answering questions.

## 1.3.0

- Added: URLs in AI responses are now rendered as clickable links (open in new tab).
- Changed: Welcome message is now generic ("Ask me anything about this site") rather than using the site name.

## 1.2.0

- Fixed: Nonce verification now uses the `wp_rest` action and `X-WP-Nonce` header — the WordPress standard for REST API requests. The previous approach failed for logged-in users.
- Added: Settings link in the Plugins list page.

## 1.1.0

- Added: Custom Instructions field for persona and tone customization.
- Added: Automatic indexing of all public post types (no hardcoded types required).
- Added: Generic ACF support — all string-valued fields included automatically.
- Added: `prefers-color-scheme: dark` support alongside `data-theme="dark"`.
- Added: 80,000-character context cap to prevent oversized API payloads.
- Added: Anthropic API error response handling (distinct from network errors).
- Added: Internationalization — all user-facing strings wrapped for translation.
- Added: `uninstall.php` — cleans up all options and transients on deletion.
- Changed: System prompt now uses site name and description from WordPress settings.
- Changed: Welcome message now includes the site name dynamically.
- Fixed: Removed redundant `is_admin()` check inside `wp_footer` hook.
- Fixed: Removed `apply_filters('the_content')` call outside the loop.
- Fixed: Plugin header now includes all required fields (URI, License, Text Domain, PHP/WP version requirements).
- Fixed: API key length-limited on save.

## 1.0.0

- Initial release.
