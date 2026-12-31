=== Menagerie ===
Contributors: billywilcosky
Tags: images, webp, avif, performance, cache, privacy
Requires at least: 7.1
Tested up to: 7.2
Requires PHP: 8.0
Stable tag: 3.2.0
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

You also get upload toasts, **Tools > Image Converter**, a **View metadata** action in the Media Library, and cache stats with cleanup and clear-cache buttons. Clearing the cache leaves originals alone.

== Installation ==

1. Upload the plugin and activate it. Menagerie needs WordPress 7.1 or newer.
2. Open **Settings > Menagerie**.
3. Leave the defaults on, or change upload format, fallbacks, cache limits, and the GPS setting.
4. Upload images as usual.

To convert images already in the Media Library, use **Tools > Image Converter**.

== Frequently Asked Questions ==

= Do I still need a CDN or other image plugins? =

Menagerie covers conversion, on-demand resizing, responsive delivery, JPEG fallbacks, Open Graph images, and cache cleanup on your own host. A CDN can still sit in front of the site if you already use one.

= Will this break images that are already on my site? =

No. Existing originals and thumbnail files stay where they are. Menagerie only creates a new copy when a requested size file is missing. Clearing the cache never deletes Media Library files.

= Does Menagerie delete my original uploads? =

Originals, WordPress attachment files, and JPEG companions stay in place. Cache cleanup only removes generated copies in `uploads/menagerie-cache/`. The exception is a new upload that still cannot be verified clean after GPS removal. That file is moved out of the public uploads path so location data is not served.

= Why skip WordPress thumbnails? =

WordPress normally writes several extra files for every upload, even if a page never uses them. With on-demand generation on, new uploads keep the original, and Menagerie creates a size the first time it is requested. Later requests reuse the cached copy.

= What is the JPEG companion? =

AVIF and WebP are smaller, but some browsers and social networks still need JPEG. The companion is an extra JPEG stored in uploads and linked to the attachment. It is not a second Media Library item. Social previews use that JPEG when Open Graph rewriting is on.

= How do I convert new uploads to WebP or AVIF? =

Go to **Settings > Menagerie > Upload output format**. Choose WebP or AVIF. Leave **Keep as uploaded** if you want stock WordPress behavior.

= How do I convert old Media Library images? =

Use **Tools > Image Converter**. Pick a format and run the batch. Quality and **Convert when useful** are in **Settings > Menagerie**.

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

= 3.2.0 =
* Format conversion now copies copyright, creator, and other non-location metadata onto the converted file, including AVIF.
* XMP location cleanup parses the packet, so unusual location markup is removed when it can be verified.
* If a new upload still cannot be verified clean, Menagerie re-encodes it when possible. If that also fails, the file is moved out of the public uploads path so GPS is not served.
* Plugin description, documentation, and translations now include GPS privacy.

= 3.1.0 =
* New uploads can have GPS and matching XMP/IPTC location data removed from the image file. Copyright and other non-location metadata stay.
* Existing library files are not rewritten on update. Converted, companion, and on-demand copies are stripped when they are created.
* If GPS cannot be verified as removed, Menagerie logs the failure, does not mark the image clean, and does not serve an unverified processed copy.
* Media Library images have a View metadata action that shows the file's EXIF, XMP, and IPTC fields.
* On-demand delivery is more reliable: cache writes, signed URLs, missing size files, srcset, REST sizes, and picture fallbacks were reviewed and fixed.
* Cache responses now send long-lived cache headers, and leftover generation locks no longer block cleanup.
* Existing originals and thumbnail files are still left in place.
* Tested up to WordPress 7.2.

= 3.0.0 =
* On-demand image generation: new uploads can skip WordPress intermediate sizes, and Menagerie creates a resized copy only when requested.
* Responsive delivery rewrites local images with srcset candidates and can serve WebP or AVIF when the server can encode them.
* Generated copies live in a separate uploads cache with cleanup, inactivity expiration, and a maximum size. Clearing the cache never deletes original uploads.
* Existing thumbnail files are left in place. If generation fails, the original image is served.

= 2.0.4 =
* Open Graph: regenerate missing JPEG companions on demand when building og:image.

= 2.0.3 =
* Open Graph: add SEOPress support (seopress_social_og_thumb / Twitter thumb filters).

= 2.0.2 =
* Open Graph: harden attachment URL lookup (_wp_attached_file + featured basename match) so AVIF/WebP og:image URLs resolve to their JPEG companion.
* Open Graph: rewrite via a full-page buffer so nested wp_head buffers from cache/SEO plugins cannot leave AVIF in place.

= 2.0.1 =
* Open Graph: rewrite existing og:image / Twitter image metas in place (Jetpack, themes, SEO plugins) instead of printing a duplicate JPEG tag after an AVIF one.
* Native OG image tags only when nothing else already printed og:image.

= 2.0.0 =
* Pivot to WordPress 7.1+ media companion: remove client-side upload optimizer/WASM/conflict detector and CSMP disable filter.
* Optional upload output format: keep as uploaded, or convert JPEG/PNG to WebP or AVIF via `image_editor_output_format` (honored by WP 7.1 CSMP and server editors).
* When AVIF is selected but the attachment stays JPEG/PNG, server-side WebP rescue when the host can encode WebP.
* Editable upload toasts (admin + front end) for conversion success, WebP fallback, failure, and companion creation.
* Server-only JPEG companions after WP upload finalize (create and update metadata), with sized companions and picture/OG fallback.
* Slim settings: companion, picture, Open Graph, converter quality / convert when useful.
* Admin notice when the selected modern format cannot be encoded on the server (non-CSMP browsers).
* Requires WordPress 7.1+.

= 1.2.0 =
* Optional JPEG companion generated in the browser from the original image (not a Media Library attachment).
* Automatic `<picture>` fallback for AVIF/WebP when a companion exists.
* Open Graph prefers the JPEG companion (Yoast/Rank Math filters or native tags).
* Tools > Image Converter generates companions for AVIF/WebP when enabled in Settings.
* Companion files and meta cleaned on attachment delete and uninstall.
* Admin notice when the server cannot encode the selected modern format for intermediate sizes.

= 1.1.1 =
* Rename Tools menu/page to Image Converter.

= 1.1.0 =
* Tools > Image Converter: batch-convert the Media Library to AVIF, WebP, PNG, or JPG with a progress bar and failure summary.
* Uses Menagerie quality, max dimensions, and "Convert when useful"; skips GIF/SVG; respects host encoder support.

= 1.0.4 =
* WordPress 7.1 compatibility: disable core client-side media processing while Menagerie handles uploads to avoid double compression.
* Fix nonce verification so valid half-life tickets are accepted for upload meta and notice dismiss.
* Accessibility: settings checkbox labels use the control title; toast region label is localized; dismiss glyph is hidden from assistive tech; reduced-motion skips toast auto-dismiss.
* Harden upload meta (non-negative byte sizes, image MIME only); clean attachment/user meta on uninstall.
* Server-side fallback skips the metadata "update" pass used by deferred/finalize flows.
* Tested up to WordPress 7.1.

= 1.0.3 =
* Internal version alignment (header/constant); no user-facing changes beyond 1.0.2.

= 1.0.2 =
* Fix MIME type wasm error

= 1.0.1 =
* Readme updates

= 1.0.0 =
* Initial release.
* Skip a second browser encode at upload time when the file was already optimized (e.g. front-end file picker + XHR), improving parity with admin uploads and reducing duplicate work.
* Idle-time encoder prewarm (native probes; WASM AVIF touch when Advanced encoders are on).

== Upgrade Notice ==

= 3.2.0 =
Keeps copyright through format conversion, hardens GPS cleanup, and stops serving a new upload that could not be verified clean. Existing library files stay in place until Menagerie processes them.

= 3.1.0 =
Adds GPS privacy for new and generated images, a Media Library metadata viewer, clearer documentation, and more reliable on-demand delivery. Existing library files stay in place until Menagerie processes them.

= 2.0.4 =
Regenerates missing JPEG companions when Open Graph needs them (e.g. after uninstall or Media Cleaner).

= 2.0.3 =
Adds SEOPress Open Graph image rewriting so social previews use the JPEG companion.

= 2.0.2 =
Fixes Open Graph JPEG companion replacement when attachment URL lookup fails or page cache nests output buffers.

= 2.0.1 =
Fixes Open Graph so social previews use the JPEG companion when a theme or Jetpack already prints og:image as AVIF/WebP.

= 2.0.0 =
Requires WordPress 7.1+. Optional WebP/AVIF upload conversion via WordPress's native format filter; JPEG companions, picture/OG fallback, and Image Converter.

= 1.2.0 =
Adds JPEG companion files, picture fallback, and Open Graph JPEG support. Disable "JPEG companion" in Settings for previous upload-only behavior.

= 1.1.1 =
Tools menu renamed to Image Converter.

= 1.1.0 =
Adds Tools > Image Converter for batch Media Library format conversion.

= 1.0.4 =
WordPress 7.1 compatibility, security and accessibility fixes. Recommended update.

= 1.0.2 =
MIME type console error fixed.

= 1.0.0 =
Initial release.
