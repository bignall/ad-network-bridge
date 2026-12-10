=== Ad Network Bridge ===
Contributors: rbcreativesolutions
Tags: ads, ad network, html ads, pulse question
Requires at least: 6.4
Tested up to: 6.9
Requires PHP: 8.1
Requires Plugins: ad-network
Stable tag: 0.1.0
License: GPL-2.0-or-later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Turns content from your other plugins into Ad Network ads. Starts with Pulse Question: each question becomes an HTML ad.

== Description ==

Ad Network Bridge makes Ad Network ads from what's already on your site, so you don't have to design an ad for every post.

**Pulse Question** (the first integration)

* An ad for each question, made when it goes live. Questions from before can get theirs with "Make ads" in the bulk actions of the question list.
* One rolling "Today's question" ad that moves on to the new question each day, keeping its views and clicks.
* Each ad comes in every turned-on Ad Network size that suits it: banners, rectangles and tall sidebar units. Long questions get smaller type instead of being cut off.
* Ads are rebuilt by themselves when a question is edited or gets answers, and when you change the templates, colours, wording or ad sizes. Versions you add to an ad by hand are left alone.
* Trashing or deleting a question trashes or deletes its ad.
* A small line along the bottom says where the ad comes from ("From PulseQuestion.com · answer it there"). You choose the wording.

**Templates**

Ads are plain HTML built from templates, one for each layout. Use the built-in ones, or change them under Ads → Bridge → Templates, with a preview of every size.

The ads use inline styles only, so they keep their look when they are shared with your other sites through Ad Network's sharing or the members exchange. Sites that import them need Ad Network 0.26.2 or later, which keeps the layout styles (`display`) these ads use.

== Changelog ==

= 0.1.0 =
* First release: Pulse Question questions as HTML ads, with a rolling "Today's question" ad, editable templates and a preview.
