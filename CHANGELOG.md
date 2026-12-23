# Changelog

All notable changes to this plugin are documented here.

The format is based on [Keep a Changelog](https://keepachangelog.com/en/1.1.0/),
and this project adheres to [Semantic Versioning](https://semver.org/spec/v2.0.0.html).

Entries up to 1.10.2 were carried over from `readme.txt`, which stays as the
WordPress-facing copy of the same history.

## 1.31.2

- Course purchases sent to DataTalks now carry the buyer's website user ID as sso_id, which DataTalks requires. The account SureCart has linked to the purchase is used, or else the one with the buyer's email. A buyer whose account is not made yet is looked for again for a few minutes, then skipped with a line in the sync log. The "Send a test purchase" button now uses a real test user (made once, wso-test-buyer@example.com). The purchases switch stays off.

## 1.31.1

- The Appraisals page shows each visitor only the online appraisal price for their own country, with a button straight to the checkout. WSO can change the prices, the checkout links and the button words on the page.
- Country prices are now right for every visitor, including on the pricing pages. The server keeps one copy of each page, so some visitors could be shown another country's prices.
- New and switched off: the end of course popup. Once, after someone finishes a course, it shows their certificate and the next level or certificate, with the price for their country. Switch on "End of course popup" in BlueWorx Labs.
- WSO can look at the level upgrades and the popup before they are switched on: add `?wso-preview=choose` to the Referee Pricing address.
- Draft pages have a "Private link" under their name on the Pages screen. WSO can open it without signing in, to check a page before it is published.
- The DataTalks Sync screen can send one made-up buyer, to see whether DataTalks accepts the purchase details before real buyers are sent.
- The shared page lock is updated to 1.2.2: WSO can change words, photos, links and lists, but not the design of a section.

## 1.30.0

- New and switched off: DataTalks can be told when someone buys Level 1 or above, or a player certificate: their name, email, what they bought and when. Nothing is said about marketing consent. Switch on "Send course purchases to DataTalks" on the DataTalks Sync screen once DataTalks has confirmed the field names.

## 1.29.0

- New and switched off: members who finish a referee level can move to the next one in one step. Referee Pricing shows their own levels and prices, the Subscriptions screen shows an upgrade banner, and a review screen explains the swap before they pay. Switch on "Level upgrades" in BlueWorx Labs, after a test payment.

## 1.28.5

- The Appraisals page now matches the design's spacing, columns and shapes on desktop, tablet and phone. The breadcrumb sits with the hero words, and the face to face photo is plain.

## 1.28.4

- The Workshops page now matches the design on desktop, tablet and phone: the hero words sit at the bottom with both buttons the designed size, the workshop cards, add-ons, booking steps and testimonials use the designed widths, spacing and text sizes, and the custom programme photo is square-cut. A page already made from the layout keeps its old hero.

## 1.28.3

- The Courses page now matches the approved design on desktop, tablet and phone: the hero words sit at the bottom and line up with the logo, each card's facts follow its summary, each benefit is on its own line (type " / " between them), the buttons are the designed size, and the arrows only show when there are more cards than fit. The small blue labels and the Register Interest button stay a darker blue than the design, so they are readable.

## 1.28.2

- The Courses page layout: every VIEW COURSE button now goes to its course. Level 1 went to a page that does not exist, and Level 0 and the Tournament certificate had no button.
- The Event Management, Appraisals and Workshops layouts now link to each other at the addresses the pages really have. Pages already made from a layout keep the links saved in them.
- The "Ready to referee at national level?" banner, when the plugin creates it, now sends people to the Level 1 course. A banner already on the site keeps its saved link.

## 1.28.1

- People who buy a course or certificate while signed out, using the email of an account they already have, now get their course. SureCart 4.14.0 (26 November) stopped connecting those purchases to the account, so buyers paid and the course never appeared. The plugin now adds the course they paid for to the account with their email. It does not connect the account to the shop's customer record, so nobody can see another person's orders or cards. If the purchase is refunded or cancelled, the course is taken back. Purchases made before this update are not changed.

## 1.28.0

- The request section on the Workshops page (and any other page that uses it) now has a dropdown in its settings that lists the SureForms forms by name, plus "No form: show the button instead", so you no longer type a form ID. Pages that already have an ID typed in keep showing their form, and the dropdown lists that ID as "Form N (not in the list)" if it is not one of the site's forms. If SureForms is switched off, the settings show a short note instead of the dropdown, and the button is shown on the page.

## 1.27.0

- New Courses page layout ("Courses page" in the WSO pages patterns, and "Create a page" on the Content screen): a Find Your Course hero, a sticky jump links bar (For Referees, For Players, For Fans), a course slider for referees and another for players, and a For Fans band with a coming-soon card. Each course card shows its level, an optional tag, title, summary, format, price and (for referee levels 1 to 4/5) benefits, with a View Course button. The sliders swipe on a phone and have previous and next arrows. WSO can change every word, the photo, and each card's tag, facts, link, and whether it shows, but not the layout. Three new sections (Jump links bar, Course slider and Spotlight) and a larger hero size make this up. Level 0 and the Tournament player certificate have no View Course link yet: WSO sets those. The newsletter band is left to the site's footer. The page is made from the layout as a draft.

## 1.26.0

- Pages built from the WSO page sections (Appraisals, Event Management, Workshops) now say "WSO page" in the Source column of the Pages list. As with the other plugins' pages, they can no longer be binned or deleted.

## 1.25.0

- The support chat now shows to admins only by default. A new setting on the BlueWorx Labs screen, "Who sees the support chat" (beside the Support chat switch), lets you choose Admins only (signed-in users who can manage the site) or Everyone. Sites updating from 1.24.x start on Admins only, so visitors stop seeing the chat straight away; choose Everyone to show it to all again. The Support chat switch still hides the chat from everyone when it is off. If a caching plugin stores whole pages, clear the cache after changing this.

## 1.24.5

- Event Management page saved by the first layout (1.19.1, 13 Nov) now draws the way the design has it, with WSO's words unchanged and nothing re-entered. The intro's blue highlight moves from "single-fee, turnkey solution" to the closing line, "— to make the process as seamless as possible.", on a new line. This happens when the page is drawn: the saved page is not rewritten, and an intro WSO has reworded in any way is left exactly as they wrote it. The ticked items saved as one list per step already read correctly.
- The steps and proof photographs now load at once and decode when asked to, instead of loading lazily and decoding in the background, which left the steps photograph blank (an empty right half) until someone scrolled to it.

## 1.24.4

- Updated the page lock to the shared version 1.0.9. Pages lock the same way; the lock now reads hand-written HTML, SVG pictures and maths the way a browser does, so text beside them stays editable and nothing extra can slip into a locked section.

## 1.24.3

- Appraisals page text sizes now follow the Figma type scale (file 2T8kLnGHB3NBbhyngS0YPJ). Desktop: the intro heading and its blue line are 36px on a line of 1.15, at most 1000px wide so they wrap as the design does. Eyebrow labels (and the small headings over the notes) are 14px semibold on desktop and phone. Small text (intro columns, intro and framework notes, option steps and notes, price notes) is 14px on a line of 1.5. Body text (framework paragraph, option intros, call to action side text) is 16px on a line of 1.6. Phone: the hero heading is 40px, the framework and call to action headings 32px, and the option titles 22px. Other pages are unchanged.

## 1.24.2

- The upgrade step that carried over each form's old consent pick is removed. When the DataTalks settings are read, the old per-form consent pick is simply dropped. The Active list stays exactly as saved: forms on it send, forms off it don't, and the update itself does not change the list. After updating from 1.24.0 or earlier, check the Active list on the DataTalks Sync screen: a form that showed Inactive under the old consent rules but was still on the saved list now shows Active and sends, so switch off any form that has no compulsory marketing consent box.

## 1.24.1

- Sign-up forms sent to DataTalks no longer read or judge any consent wording. Every form marked Active on the DataTalks Sync screen sends its sign-ups to DataTalks, and an Inactive form sends nothing. The client owns the compulsory marketing consent box on their forms, so the settings page no longer asks for a consent box per form: it shows one plain line, "Only switch on forms that have a compulsory marketing consent box. Everyone who submits an active form is added to WSO marketing." This replaces the consent-box rules described in 1.23.0 to 1.23.5. Email and name reading (including inside repeaters) is unchanged.
- A repeater that submits one list per field keeps each list position as its own row, so an email in the first row and a name in the second are never sent as one person.
- A value nested under another block (such as an emergency-contact block with an email subfield) is no longer read as the form's Email field; only the field's own groups and repeaters count.

## 1.24.0

- The Handover support chat button now shows on every page of the public site (not in wp-admin). The plugin loads Handover's chat script itself, so nothing is pasted into a page. It can be switched off on the BlueWorx Labs screen under Plugin functions, Frontend, "Support chat"; it is on by default.
- New block "Support chat" (in the Widgets group) for the embedded chat window: full width, 640px tall, rounded corners, no border. The page it goes on is still to be confirmed with WSO. It is a plain block, so it can be placed on a locked page like the sections, and it works whether or not the chat button is switched on. It also stays full width inside a Row or Group, including a Group with a narrow text column.
- Nothing else on the site changes.

## 1.23.5

- Marketing consent wording must now be explicit about WSO. A box qualifies only when it names WSO (or World Squash Officiating) and asks to hear from WSO: marketing, news, offers, updates, a newsletter, or being kept in touch or contacted. A box about anything else, about another organisation, or worded as a refusal ("do not send me marketing") no longer qualifies. Clear opt-ins such as "WSO may email me about events" or "Keep me posted on WSO news" now do. A site can add other names for the organisation with the `blueworx_datatalks_consent_organisation_names` filter.
- An Email field inside a repeater or group is read again, and so is a consent box there, including when the value is sent as a list.
- A custom consent box offered by a site's own code with no block ID (it is named by its slug) can be picked as a form's consent box, as long as no other field on the form shares the slug. It follows the same rules as every other box: required, not pre-ticked, explicit wording, and ticked in the submission.
- WSO must be named as the sender in the same part of the wording that asks to hear from it, so "I accept the WSO terms and agree to hear from my club" no longer qualifies. A promise elsewhere in the wording ("WSO will never share my email") does not stop a clear opt-in qualifying, and "WSO partners" do not count as WSO.
- When the sign-up email comes from a repeater row, only a consent tick in that same row (or a box outside every repeater) counts; another row's tick no longer authorises it. A number below the top level of a submission is a list or row position, never a field's slug.
- A custom box's slug must be unique among every field on the form, not just those of its own type. A box picked by slug is saved as `slug:<slug>`, so it can no longer be confused with a box whose block ID is the same text (earlier saved picks, which are block IDs, keep working).
- Consent wording is read more carefully: a box that names another sender ("WSO news from my club") or refuses contact ("I would prefer not to receive…") does not qualify, a promise about what WSO will not do with the email ("never use my email for third-party marketing") does not undo a clear opt-in, and words in brackets stay with the part around them ("receive emails (including offers) from WSO").
- A consent tick inside a repeater row counts for an email from that same row, including when the box sits in a group inside the row. When a site's own code supplies the email, only a tick outside every repeater counts. A custom block outside SureForms that shares a slug is counted when checking the slug is unique, a custom block ID can no longer read like a "slug:" pick, and an Email field name ending in a number is matched again.
- Only a form whose picked, compulsory consent box was ticked in the submission sends anyone to DataTalks. Tests cover each change.
- A box that only says WSO will contact the person ("WSO will contact me to confirm my booking") is no longer an opt-in: the wording must give permission (agree, would like, subscribe, "WSO may email me", and so on), and contact about a booking or order, with no marketing named, never counts. "World Squash Federation" is no longer read as WSO; only "WSO" and "World Squash Officiating" are (more names can be added with the `blueworx_datatalks_consent_organisation_names` filter).
- A list in one opt-in statement ("newsletters and event invitations from WSO", "news, offers & events") stays together, so it qualifies again.
- The name sent with a sign-up now comes only from the same repeater row as the email, or from outside every repeater; with no match the name is left blank.
- A consent box picked in the settings is saved exactly as offered (a slug such as `caf%c3%a9` is no longer rewritten), and a pick that is not one of the form's eligible boxes is dropped.
- An exact block ID wins over a numbered one: with boxes `marketing` and `marketing-1`, ticking one no longer counts as ticking the other.
- The plugin no longer needs the optional PHP Ctype extension.
- Permission must be given in the same sentence as the contact: "I agree to the privacy policy. WSO will email me about my application" no longer qualifies. Messages about the person's own booking, order or payment ("booking updates") are not marketing; emails about events and ticket sales are, and "would love to receive" counts as agreement.
- Each item of a list has its own sender: "newsletters from WSO and event invitations from my club" is an opt-in to WSO's newsletters.
- A longer block ID that fits a submitted name wins over a shorter one, so "marketing-lbl-extra" is never read as the box "marketing".
- When the same email is in more than one repeater row, a name is sent only if every one of those rows gives the same name; a first name from one row is never joined to a last name from another.
- A repeater that submits flat numbered names (`…-0`, `…-1`) keeps each number as its own row, so a consent tick from row 1 never covers the email in row 0.
- The person must agree to the contact itself: "I accept the privacy policy, which explains how WSO will contact me" is not an opt-in. Whether a message is a service message (a booking) or marketing is judged separately for WSO's own part of a sentence, "WSO might email me" is a prediction, not permission ("may" and "can" are), a promise in brackets ("we will never share your details") no longer cancels a clear opt-in, and "I consent to WSO sending me marketing emails" qualifies.
- The repeater a numbered field sits in is now part of its row, so a tick in one repeater's first row no longer covers an email in another repeater's first row.
- A policy the person accepts is cut off together with what it goes on to explain ("I accept the privacy policy, which explains when WSO may email me" does not qualify). A refusal in brackets ("do not email me") still counts; only a promise there is ignored. A list is judged for WSO's own parts together: "WSO updates and reminders about my booking" is a service message, while "newsletters and booking confirmations from WSO" is an opt-in. "I consent to my club sending me marketing emails and to WSO notifying the organisers" does not qualify, because WSO must be the one contacting the person. "Marketing emails that WSO might send me" qualifies when the person clearly consents, and a promise elsewhere in the sentence ("WSO will never share my details") no longer cancels the opt-in.
- A note or promise addressed to the reader ("you can unsubscribe if you no longer wish to receive them", "we will not contact you more than once a month") is ignored, in brackets or not; only a refusal in the person's own words ("do not email me") rejects a box. Permission has to come from the parts of the wording that speak for WSO, so "I'd like my club to send me offers, and WSO will email me event updates" does not qualify, and neither does "WSO emails about my booking and my club's newsletter". Only the clause a policy explains is cut off after it, so "I accept the privacy policy, which explains how WSO uses my data, and wish to receive WSO newsletters" qualifies.

## 1.23.4

- Appraisals page, round 2 check against Figma. The page was taken through the full process again: text sizes, the hero words at the bottom, the blue phrase on its own line on desktop and the face to face photo with only its blue panel all match and are unchanged. One fix: on a phone the dark wash over the hero photo was still so heavy that the photo was close to black at the top. It is now light at the top and heavy only behind the words, and the breadcrumb carries its own strong dark backing, however many rows it wraps to, so its links keep 4.5:1 contrast even over a white photo. Tests now check that contrast and that the photo below the breadcrumb keeps about two thirds of its brightness. Desktop, Event Management and Workshops are untouched.
- The page lock copy was compared again with the foundation's `page-lock/` at tag v1 and is already identical (shared page lock 1.0.1); nothing needed copying.
- Appraisals hero on a phone, review fixes: the small yellow label above the headline now has its own dark backing, so it keeps 4.5:1 contrast over a bright photo, and the fades behind the label and the breadcrumb sit behind all the hero words, so they darken only the photo and never the headline. Two new tests cover both.

## 1.23.3

- Event Management design: a preview now shows the smaller text when the unsaved change being previewed is the Event Management layout (and the normal size when it is not), because the page is judged by the content being previewed rather than the last saved copy.
- Editor: the check for the Event Management layout now runs once for each change to the page instead of once for every section.
- Test: a page saved by the previous layout (its own intro wording) is now checked to still get the design.

## 1.23.2

- The Appraisals page (/appraisals/) now follows the Figma design more closely, on desktop and phone. Text sizes are estimates measured from screenshots of the design, set to the nearest of the theme's named sizes: the hero headline is 64px, the opening statement heading 34px, the "Book an appraisal" heading 48px, option titles 28px, body text 14px, card and list text 13px and eyebrow labels 13px (headings only on desktop; a phone keeps its current heading sizes). The hero's breadcrumb stays at the top and its words sit at the bottom; on a phone the dark wash over the hero photo is now heavy only behind the words and thins towards the top, so the photo shows. On desktop the blue phrase of the opening statement starts its own line. The yellow stripe on the face to face photo is gone.
- These changes are loaded only on the page with the slug `appraisals`; Event Management, Workshops and every other page keep their look. The video panel and stats band below "Also from WSO" are site-wide and untouched.
- The page lock copy was compared with the foundation's `page-lock/` and already matches it exactly (shared page lock 1.0.1); nothing needed copying.

## 1.23.1

- Event Management page, checked again against its Figma design. Text on every section is a fifth smaller (the sections draw themselves smaller on any page holding the proof and steps sections, so pages already made from the layout get it too and nothing in the editor can switch it; the sizes are in `assets/theme-names.css`, and nothing is smaller than 12px). The editor preview matches. A page made before this version keeps its old intro wording: change the blue words in the editor.
- Intro: the blue part is now the closing line, "— to make the process as seamless as possible.", on its own line.
- Intro highlight: the blue is the deeper blue on this page, so the closing line reads clearly on white.
- Hero: on this page only, the headline, words and button sit at the bottom of the band, with the breadcrumb at the top.
- Proof: on desktop the text is centred in the band; on a phone the photo has its blue and yellow stripes along the top.
- Steps: on desktop the photo is no longer faded and has its yellow stripe beside the blue line; on a phone the photo sits above the steps.
- The page lock was already identical to the shared version 1.0.1, so it is unchanged.

## 1.23.0

- DataTalks Sync has a new "Sign-up forms" list. Tick the SureForms forms that should send their sign-ups to DataTalks (WSO marketing) and save: those forms are Active, the rest are Inactive and send nothing. Untick a form to take it off the Active list. Only forms with a required consent checkbox can be made Active. People who submit an Active form are added to DataTalks with the name and email from the form.
- Each Active form needs a marketing consent checkbox chosen for it on the DataTalks Sync screen. Only a required checkbox (SureForms' GDPR box counts as required) that does not start ticked and whose wording asks for marketing, news or updates from WSO can be chosen, and it is checked again on every sign-up. A person is sent only when that box was ticked in their submission, so a form with no chosen box, a pre-ticked box, or a box missing from the submission sends nothing. The email comes from the form's own Email field and the name from fields labelled as a person's name, so a company name is never sent as the person's name.

## 1.22.0

- The plugin now finds and installs its own updates. When a new version is released on GitHub, WordPress installs it by itself within about twelve hours; nobody has to press Update. Other plugins' update settings are not touched. This first version has to be installed by hand once; every later one arrives on its own.
- Only a published GitHub release that carries the plugin's own zip for that exact version is ever installed. A release without that zip, or a version tag with no release, is ignored. WordPress also looks for a new release at the start of its own automatic-update pass.
- The hand-built zip now includes the update checker and the licence for the text parser inside it.
- The page lock is updated to the shared version 1.0.1. Pages lock the same way for client logins.

## 1.21.0

- Every page is now locked with the shared page lock. A client login can still change the words, photos, links and lists on a page, and show or hide a section, but can no longer add, move, remove or restyle a section. New pages are locked from the moment they are made, and the pages already built from the sections are locked the first time an administrator opens wp-admin after the update. Only an administrator can unlock a page.
- Lists in the sections are now proper list fields: tags, ticked items, workshop details, steps and prices each have add, move and remove buttons instead of a "one per line" box. Pages already built keep working and look the same.
- Hide on a section now hides it on the live page. Hiding a section everywhere needs WordPress 6.9 or later, and hiding it on particular screen sizes (such as phones) needs WordPress 7.0 or later; on older WordPress the sections always show. A page whose hero is hidden keeps its normal page title as its main heading, on the screen sizes where the hero is hidden.
- SureRank's focus keyword check now reads the words the sections draw, so a keyword typed into a section is found.
- The colours, fonts and text sizes the sections use now sit in one file, `assets/theme-names.css`, using the theme's names.

## 1.20.0

- A ready-made Workshops page, built to the approved design: the five workshops with their details and prices, optional add-ons, a custom programme, how booking works, testimonials, and a request form. Start it from the Content screen. The request form is a SureForms form: put its ID in the request section, and until then the section shows a button to the contact page. The hero can now show a second button.

## 1.19.1

- The photos on the page sections now carry the same shading as the designs: the hero fades so the photo shows on the right, the steps photo fades into the dark band, and the Appraisals photo has its yellow stripe.

## 1.19.0

- New page sections for the block editor, and ready-made Event Management and Appraisals pages built from them. The wording on each section can be changed in the editor; the layout stays fixed.
- The Content screen now lists the Event Management and Appraisals layouts, with a button to start a new page from either, and shows every page already built from the sections.

## 1.18.0

- Referees can now reset a course they have passed, so they can take it again
  and get a certificate with the new date. Add `[wso_course_reset]` to the
  Referee Profile page to show the panel.

## 1.17.3

- The Level 4 Approved box is now gone from the profile form for everyone,
  admins included. It is only on the user's page in wp-admin.

## 1.17.2

- Referees no longer see the Level 4 Approved box on their profile, and can no
  longer approve themselves. Only admins can set it, on the user's page in
  wp-admin.

## 1.17.1

- The WSO Hero heading now keeps the capitals it was typed in, instead of the
  theme turning it all into capitals.

## 1.17.0

- The WSO Hero widget can now play its background video from YouTube. Choose
  YouTube as the video source and paste the link; it plays muted, on a loop,
  with YouTube's controls switched off. YouTube may briefly show its own
  title bar while the video loads.

## 1.16.0

- New "WSO Hero" Elementor widget for the home page hero. Pick the background
  video from the media library and it loops silently with no play button.
  The heading, both buttons and the "Founded by" logos are set in the
  Elementor panel. Visitors who ask their device for less motion see a still
  image instead of the video.

## 1.15.0

- Every button on the strategy page can now be switched off in Content → Edit
  content, without losing its wording or its link. A section where every button
  is switched off closes up cleanly rather than leaving a gap.

## 1.14.0

- The strategy page is now placed with its shortcode only. The Content screen
  shows the shortcode ready to copy, and the WordPress page you paste it into
  decides the address and whether it is published.
- The plugin no longer serves the page at its own /wso-strategy/ address, so
  that address is free for a WordPress page to use.

## 1.13.0

- The strategy page can now be placed on an ordinary WordPress page with the
  shortcode `[wso_strategy]`, so it carries the site's own header, navigation
  and footer. Its built-in address still works; switch that off under Content
  once a WordPress page is carrying it, so the same content isn't at two
  addresses.

## 1.12.0

- The strategy page's words, photographs and buttons can now be edited in
  wp-admin, under Content → Edit content. Leave a field empty to keep the
  wording the plugin shipped with.

## 1.11.0

- **New page: WSO Strategy 2025–2028**, at `/wso-strategy/`. The vision, the four strategic priorities, what WSO delivers, and the closing call to action — built in code from the design, and the first page moved off the page builder. It is a full-screen page with no site header or navigation, so nothing competes with it.
- **New Content screen** in the main admin menu. It lists the pages the plugin serves, and for each one you can switch it off or change its address. Switching a page off makes its address genuinely stop existing, for visitors and search engines alike; changing the address takes effect straight away.
- An address already used by a WordPress page is refused, with a message saying so, rather than quietly breaking whichever page loses.
- The page is built on the WSO design system's own brand tokens — colours, spacing, corner radii and the Inter typeface — so it cannot drift away from the rest of the brand.
- **The two "download the strategy" buttons are inactive** until the PDF is supplied — they appear, greyed out, rather than sending anyone to a dead link. Send me the file and they go live.

## 1.10.3

- **Nothing changes on the site.** This release is repository housekeeping only: the plugin now follows the shared BlueWorx project standard, so every change to it from here on is linted, tested and packaged the same way as our other plugins.
- The main plugin file is renamed to `blueworx-client-wso.php` to match the plugin's folder. **On update, WordPress treats this as a new file and switches the plugin off — reactivate it once under Plugins.** Nothing else is affected; settings, banners and user data are untouched.
- All PHP is reformatted to the WordPress coding standard. No behaviour changed.

## 1.10.2

Banners floating in the top centre, bottom centre or middle of the screen are now much wider, with larger text and buttons, so they read as a proper banner rather than a small pop-up. Banners in the four corners are unchanged.

## 1.10.1

Banners now has its own item in the main admin menu instead of sitting inside BlueWorx Labs.

## 1.10.0

Banners: a new Banners screen lets you create promotional banners and choose who sees them. Pick the roles that can see each one, write the headline, hero text and sub text, add up to two buttons, and choose one of four looks. Banners can appear automatically on the portal, be dropped anywhere with a shortcode, or float over the page in one of seven positions. You can also set start and end dates, restrict a banner to certain pages, and let visitors dismiss it.

The built-in Level 4 banner has moved into this screen, so you can now edit its wording yourself. A ready-made banner offering Level 0 referees the Level 1 course is included and switched on.

## 1.9.0

User Database (/wso-user-database/) — new "WSO User Export" button for administrators. It downloads a fixed report with no options to set: name, email and country, then a pass/incomplete status and completion date for each of the seven courses, and the Level 3 status. WSO Reps do not see the button and cannot download the report. Can be switched off under BlueWorx Labs → Reporting.

## 1.8.5

User Database (/wso-user-database/) — fix: the Export CSV download left out the course completion columns, so the file never matched what Report Settings had been changed to show. The download now contains exactly the columns on screen.

## 1.8.4

User Database (/wso-user-database/): the "← Dashboard" link in the page header is now administrator-only. It points at wp-admin, which is not a destination WSO Reps should be sent to, so it is no longer rendered for them. Administrators are unaffected.

## 1.8.3

Referee Profile (/portal/referee-profile/) — fix: the Date Of Birth field rendered as a plain text box with no date picker, and the whole profile form appeared unstyled. Builder-driven post types now qualify on post type, so ACF's assets load on those pages while ordinary pages still only load them when the shortcode is actually present. Saving was never affected.

## 1.8.2

User Database (/wso-user-database/) — security: WSO Reps are now restricted to an allowlist of report fields (Country, Federation, Level 3 Status, Level 4 Approved, Tournament Accreditation, Latest WSO Course). Previously only PSA Group Communications was withheld, which left other user-profile fields — including personal data such as date of birth, gender, phone, and home address, plus internal identifiers — reachable by a Rep as table columns or via a crafted request. The restriction is enforced server-side at a single boundary and fails closed: any field added in future is administrator-only until explicitly allowed for Reps. Administrators are unaffected.

## 1.8.1

User Database (/wso-user-database/): the **Report Settings** column-configuration control is now administrator-only. WSO Reps get a fixed report view and no longer see the Report Settings button.

## 1.8.0

Admin menu: **DataTalks Sync** and **BlueWorx Labs** are now top-level items in the main admin sidebar instead of sitting under Settings, each with its own icon. Their URLs are unchanged, so existing bookmarks still work.

User Database (/wso-user-database/): the per-course LearnDash completion data from the Course Report is now shown in the on-screen table as well as the CSV — Status, Completion Date, and Expiry Date for the courses that expire, giving 19 course columns, toggled individually from a new "Course completion columns" group in Report Settings. They are display-only and country-scoped like the rest of the table.

Report buttons: the page-header button row now wraps cleanly instead of overflowing. The Pan-American regions read as "Pan-Am North" and "Pan-Am Central & South" instead of the raw keys.

Report downloads: the export rate limit is now per report instead of one shared 60-second lock per user, and the window is shortened to 15 seconds.

## 1.7.1

Version bump to refresh the User Database page assets, so caching layers cannot serve an earlier copy of the JavaScript against updated page markup. No functional change from 1.7.0.

## 1.7.0

User Database (/wso-user-database/): the page is now open to WSO Reps as well as administrators. Reps see only users in their own country — in the table, filter dropdowns, the Site users total and the CSV export — while administrators continue to see everyone. Added one-click report download buttons to the page header, which ignore the table's filters. The tournament report is administrator-only because its data has no country dimension to scope by. A Rep whose profile has no country set now sees an explanatory notice instead of a silently empty table. Added a Course Report download: a CSV of every user's LearnDash course completions, plus Federation, Country and Level 3 Status.

## 1.6.3

Level 4 banner: the notice now appears on every portal page, not only the portal home, and is restyled to sit centred within the portal content grid.

## 1.6.2

Level 4 banner: enrolled referees who haven't completed the Level 4 – Continental course now see the notice even when they are administrators.

## 1.6.1

Level 4 banner: added an admin-only preview override (`?wso_level4_preview=1`) and admin-only browser-console diagnostics.

## 1.6.0

Portal (/portal/): referees enrolled in the Level 4 – Continental course who haven't completed it now see an amber notice at the top of the portal, with a button through to the course. It hides automatically on completion and can be toggled off under Courses / LearnDash in the Labs settings.

## 1.5.1

User Database page (/wso-user-database/) filter-bar tweaks: the search box, Role dropdown and Rows selector stay on the first row, with the variable filter buttons wrapped onto a second row. The "Config Report" dropdown now layers above the sticky filter bar.

## 1.5.0

User Database page (/wso-user-database/): ACF value filters moved into the filter bar as dropdowns next to Role. The column picker moved into the header and is renamed "Config Report". Every column is now sortable except Role. Filtering behaviour and CSV parity are unchanged.

## 1.4.0

User Database page (/wso-user-database/): each ACF field enabled as a column now offers an inline value selector to filter the table and CSV export to specific values. Selecting values in one field matches any of them; selecting across fields requires all.

## 1.3.1

User Database page (/wso-user-database/) presentation tweaks: the Weglot language switcher is hidden on the standalone page, and the search/filter bar is pinned to the top while scrolling.

## 1.3.0

Removed the SureCart integration from the User Database page. The standalone table and CSV export now show WordPress and ACF user data only. The site-wide SureCart features are unchanged.

## 1.2.4

Resolved the Plugin Check text-domain findings at their root: the deployment package now ships under the hyphenated slug folder `blueworx-client-wso/`, so the install folder, plugin slug and Text Domain header all match.

## 1.2.3

Plugin Check compliance pass. Restored the valid text domain `blueworx-client-wso`, fixed the deployment package so it ships only production files, and added a repeatable build script that packages from an explicit allowlist.

## 1.2.2

Plugin Check compliance pass. Hardened superglobal handling, scoped the remaining sniff exceptions to precise `phpcs:ignore` directives, and prefixed the uninstall routine's local variables.

## 1.2.1

Security hardening for the front-end ACF profile form. Non-privileged submissions are clamped to the submitter's own user object, and the `country` field is set-once for non-admins, preventing a user from pivoting their export scope to another region.

## 1.2.0

Imported the 24 legacy WSO "Code Snippets" into the plugin as individually toggle-able features on the renamed "BlueWorx Labs" settings page. Security hardening across the board: the tournament bracket export and Federation API are no longer publicly accessible, the reporting CSV exports enforce capability checks and nonce verification with per-user rate limiting, ACF field reads are guarded, CSV-injection protection is extended, and debug output is removed from production code.

## 1.1.2

Plugin Check compliance pass. Renamed the text domain to the valid slug, moved the standalone page's assets to `wp_enqueue_style()`/`wp_enqueue_script()`, and scoped the remaining sniff exceptions.

## 1.1.1

Code-review hardening of the 1.1.0 work: DataTalks sync no longer double-sends or blocks the request, several User Database correctness fixes, a stronger CSV-injection guard, and de-duplicated shared admin code.

## 1.1.0

Reworked the User Database for large sites: a standalone, admin-only full-screen page at /wso-user-database/ with real server-side pagination, on-demand SureCart fetches and a streaming CSV export. Hardened the rest of the plugin and centralised the plugin version.

## 1.0.20

Renamed the plugin to "BlueWorx Labs | World Squash Officiating" and bumped enqueued asset versions.

## 1.0.19

Resolved Plugin Check findings: matched the text domain to the plugin slug, moved scripts and styles into enqueued asset files, escaped a thrown SureCart error message, and updated the supported WordPress version.

## 1.0.18

Added a "Plugin functions" panel to the WSO Enhancements settings page recording every feature the plugin introduces, with live on/off status.

## 1.0.17

Hardened and optimised the plugin: memory-bounded user loading, the DataTalks secret key is no longer rendered back to the browser, the customer-role backfill runs once in the background, shared admin styles moved to a stylesheet, translations load, and an uninstall routine removes stored options.

## 1.0.16

Updated the plugin package to use the `blueworx_client_wso` folder name.

## 1.0.15

Prevented duplicate plugin folders from causing a fatal class error.

## 1.0.14

Added a searchable, sortable and exportable user database for WordPress, SureCart and ACF data.

## 1.0.13

Improved staff ordering permissions, protected filtered staff views, limited Level 4 scanning to the SureCart dashboard, and moved DataTalks sync to the background.

## 1.0.12

Fixed WSO staff drag sorting starting before the admin list had loaded.

## 1.0.11

Added drag-and-drop menu order sorting for WSO staff.

## 1.0.10

Improved Level 4/5 upgrade hiding for delayed SureCart rendering.

## 1.0.9

Added pagination to the DataTalks API history table.

## 1.0.8

Added browser console proof logs for Level 4/5 upgrade hiding.

## 1.0.7

Added Level 4/5 upgrade approval checks for SureCart subscriptions.

## 1.0.6

Added paid SureCart checkout profile creation and separated DataTalks and WSO functions.

## 1.0.5

Simplified the WSO Enhancements role panel layout.

## 1.0.4

Added the WSO Enhancements settings page and SureCart customer role protection.

## 1.0.3

Renamed the plugin and added a separate live toggle for LearnDash course completion sync.

## 1.0.2

Added LearnDash course completion sync for latest course.

## 1.0.1

Updated DataTalks settings layout, live integration toggle, API history, and ACF profile sync.

## 1.0.0

Initial version.
