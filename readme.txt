=== Menagerie ===
Contributors: wilcosky
Tags: images, webp, avif, performance, privacy
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 3.2.1
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Modern formats, on-demand sizes, responsive delivery, JPEG fallbacks, and GPS privacy in one plugin that runs on shared hosting.

== Description ==

Menagerie is a WordPress image plugin. It converts uploads, serves smaller sizes when a page needs them, keeps JPEG fallbacks for older browsers and social previews, and can strip GPS from new photos.

A lot of sites end up with separate plugins for those jobs, plus a CDN. Menagerie does the work on your own host with GD or Imagick. There is no outside encoding service and no extra account.

WordPress 7.1 already processes uploads. Menagerie adds:

* WebP or AVIF output for JPEG and PNG uploads, or leave files as uploaded
* On-demand sizes, so new uploads can skip the usual thumbnail pile
* `srcset` so phones get a smaller file and large screens still get a sharp one
* WebP and AVIF delivery when the server can encode them
* JPEG companions, `<picture>` fallback, and Open Graph / Twitter image rewrites
* A cache in `uploads/menagerie-cache/` with size limits, expiration, and batched cleanup
* GPS removal from new JPEG, PNG, WebP, and AVIF files, including latitude, longitude, altitude, time, direction, and matching XMP or IPTC location fields

Copyright and creator stay, including after a format conversion. Existing library files are left alone until Menagerie converts, compresses, or generates a copy of them. If a new upload cannot be verified as GPS-clean, Menagerie does not serve that file publicly.

Existing images keep working. If a thumbnail is already on disk, WordPress keeps serving it. If a new size cannot be generated, the original image is served.

= After activation =

On-demand generation, skipping new WordPress thumbnails, responsive delivery, WebP delivery, AVIF delivery, and GPS privacy are on by default. Change any of that in **Settings > Menagerie**.

You also get upload toasts, **Tools > Menagerie**, a **View metadata** action in the Media Library, and cache stats with cleanup and clear-cache buttons. Clearing the cache leaves originals alone.

== Installation ==

1. Upload the plugin and activate it. Menagerie needs WordPress 7.1 or newer.
2. Open **Settings > Menagerie**.
3. Leave the defaults on, or change upload format, fallbacks, cache limits, and the GPS setting.
4. Upload images as usual.

To convert images already in the Media Library, use **Tools > Menagerie > Image Converter**. To remove existing WordPress thumbnail files so later visits can rebuild those sizes in the Menagerie cache, use **Tools > Menagerie > Thumbnail cleanup**.

== Frequently Asked Questions ==

= Do I still need a CDN or other image plugins? =

Menagerie covers conversion, on-demand resizing, responsive delivery, JPEG fallbacks, Open Graph images, and cache cleanup on your own host. A CDN can still sit in front of the site if you already use one.

= Will this break images that are already on my site? =

No. Existing originals stay where they are. Thumbnail files already on disk keep working until you run **Thumbnail cleanup**. Menagerie creates a new copy when a requested size file is missing. Clearing the cache never deletes Media Library files.

= Does Menagerie delete my original uploads? =

Originals and full JPEG companions stay in place. Cache cleanup only removes generated copies in `uploads/menagerie-cache/`. **Thumbnail cleanup** is a separate admin action. It deletes WordPress intermediate size files and sized JPEG companions, and it does not delete originals, attachment posts, or the full JPEG companion. The exception for GPS is a new upload that still cannot be verified clean after GPS removal. That file is moved out of the public uploads path so location data is not served.

= Why skip WordPress thumbnails? =

WordPress normally writes several extra files for every upload, even if a page never uses them. With on-demand generation on, new uploads keep the original, and Menagerie creates a size the first time it is requested. Later requests reuse the cached copy.

= What is the JPEG companion? =

AVIF and WebP are smaller, but some browsers and social networks still need JPEG. The companion is an extra JPEG stored in uploads and linked to the attachment. It is not a second Media Library item. Social previews use that JPEG when Open Graph rewriting is on.

= How do I convert new uploads to WebP or AVIF? =

Go to **Settings > Menagerie > Upload output format**. Choose WebP or AVIF. Leave **Keep as uploaded** if you want stock WordPress behavior.

= How do I convert old Media Library images? =

Use **Tools > Menagerie > Image Converter**. Pick a format and run the batch. Quality and **Convert when useful** are in **Settings > Menagerie**.

= How do I remove old WordPress thumbnails? =

Use **Tools > Menagerie > Thumbnail cleanup**. Turn on **On-demand image generation** first. Cleanup deletes existing size files and sized JPEG companions, then later page views generate those sizes into `uploads/menagerie-cache/`. Originals stay. Direct links to old thumbnail URLs can 404 after cleanup, including CSS or hotlinked `-300x200.jpg` files, until a page Menagerie can rewrite requests that size again. Cleanup is an explicit admin action. It does not run on plugin update.

= Are GIFs and SVGs converted? =

No. Animated GIFs, GIFs in the Image Converter, and SVGs are left alone. Upload output format only maps JPEG and PNG.

= Does Menagerie remove GPS from photos? =

Yes, when **Remove GPS location from new images** is on. Menagerie removes GPS and matching location fields from the image file itself. This works for JPEG, PNG, WebP, and AVIF.

= Will it change images already in my library? =

No. Existing files stay as they are when you update or activate the plugin. GPS is removed from a library image only when Menagerie later converts, compresses, or generates a new copy of it. A newly generated copy does not keep GPS, even if the older original still has it.

= What metadata is kept? =

Copyright, creator, camera, orientation, and other non-location metadata stay. After a format conversion, Menagerie copies that metadata onto the new file.

= What if GPS cannot be removed? =

Menagerie first tries to rewrite the file, then re-encodes it if the rewrite cannot be verified. If the image still cannot be verified clean, Menagerie moves it out of the public uploads path, logs the problem, and does not mark the image clean. Editors can still open it from the Media Library. Use **View metadata** to see the status.

= How do I see an image's metadata? =

In the Media Library, open the image and use **View metadata**. Menagerie reads the image file and shows EXIF, XMP, and IPTC fields, including any location data that is still present.

= What happens on shared hosting? =

Menagerie generates one requested size at a time, stores it in the cache, and cleans unused copies in batches. If the host cannot encode WebP or AVIF, Menagerie falls back to a format the server can write. If generation fails, the original image is served.

== Changelog ==

= 3.2.1 =
* Tools menu is now Menagerie, with Image Converter and Thumbnail cleanup tabs. Old Tools > Image Converter links redirect to the converter tab.
* Thumbnail cleanup deletes existing WordPress size files, leftover -WxH files, and sized JPEG companions, then clears size metadata so on-demand delivery can rebuild those sizes in the cache. Originals, scaled backups, and full JPEG companions stay.
* Cleanup is batched, requires confirmation, and refuses to run when on-demand image generation is off.
* Media Library metadata is shown as text, so field names and values cannot inject HTML.

Older changelog entries are in changelog.txt.

== Upgrade Notice ==

= 3.2.1 =
Adds Tools thumbnail cleanup. Originals stay. Direct links to old thumbnail files can 404 after cleanup.
