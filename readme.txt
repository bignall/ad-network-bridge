=== Ad Network Bridge ===
Contributors: rbcreativesolutions
Tags: ads, ad network, html ads, pulse question, recommendations
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.1
Requires Plugins: ad-network
Stable tag: 0.4.1
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turns content from your other plugins into Ad Network ads. Pulse Question questions and Recommendation Shelf items become HTML ads.

== Description ==

Ad Network Bridge makes Ad Network ads from what's already on your site, so you don't have to design an ad for every post.

**Pulse Question**

* An ad for each question, made when it goes live. Questions from before can get theirs with "Make ads" in the bulk actions of the question list.
* One rolling "Today's question" ad that moves on to the new question each day, keeping its views and clicks.
* Each ad comes in every turned-on Ad Network size that suits it: banners, rectangles and tall sidebar units. Long questions get smaller type instead of being cut off.
* Ads are rebuilt by themselves when a question is edited or gets answers, and when you change the templates, colours, wording or ad sizes. Versions you add to an ad by hand are left alone.
* Unpublishing a question pauses its ad until it's published again. Trashing or deleting it trashes or deletes the ad.
* A small line along the bottom says where the ad comes from ("From PulseQuestion.com · answer it there"). You choose the wording.

**Recommendation Shelf**

* An ad for each item, made when it's published. Items from before can get theirs with "Make ads" in the bulk actions of the item list.
* Shows the item's photo (the whole product, not cropped), name, category, short description, and where to get it: "At Chewy", or "3 places to get it".
* Give an item its own ad text in the Ad tab of its editor, to use instead of the description. With Recommendation Shelf Affiliate Tools and its Anthropic API key, "Write with AI" can write it for you.
* Links to the item's page, where your store links and affiliate disclosure are.
* Rebuilt by itself when the item, its photo, its links or your stores change. Paused while the item isn't published, and trashed or deleted with it.
* Categories you don't want in ads can be left out.

**Templates**

Ads are plain HTML built from templates, one for each layout. Use the built-in ones, or change them under Ads → Bridge → Templates, with a preview of every size.

The ads use inline styles only, so they keep their look when they are shared with your other sites through Ad Network's sharing or the members exchange. Sites that import them need Ad Network 0.26.2 or later, which keeps the layout styles (`display`) these ads use.

== Changelog ==

= 0.4.1 =
* Write with AI writes livelier ad text: it compares several angles and picks the one most likely to earn a click, instead of summing up the item.

= 0.4.0 =
* The Ad box of a Recommendation Shelf item is now a tab of the item editor.
* New: Ad text, shown in the item's ad instead of its description.
* New: Write with AI for the ad text, when Recommendation Shelf Affiliate Tools is active with an Anthropic API key.

= 0.3.0 =
* Banners and rectangles show the short description when the title leaves room, trimmed at a whole word. Banners for items or questions without one say where to get it, or how many answers there are.
* The widest banner uses the longer button text.
* Existing ads are rebuilt after the update. Templates you changed yourself are left as they are.
* New template token: {blurb}. {if} parts can now be inside one another.

= 0.2.2 =
* Categories to leave out of Recommendation Shelf ads are now a list of checkboxes instead of names to type.
* Fixed: fields on the settings page ran off the right edge when the preview had wide ads.

= 0.2.1 =
* An ad is paused while its item or question isn't published, so it never links to a missing page. It comes back when you publish it again.
* Fixed: a "translation loading was triggered too early" notice, and the "headers already sent" warning after it.

= 0.2.0 =
* New: Recommendation Shelf items as ads, with their own tab under Ads → Bridge.
* New template tokens: {thumb}, {mark} and {fit}.
* Long titles with long words get smaller type instead of losing their last word.
* Ads made from posts saved in the block editor now pick up a new featured image or category on the same save.

= 0.1.0 =
* First release: Pulse Question questions as HTML ads, with a rolling "Today's question" ad, editable templates and a preview.
