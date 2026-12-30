=== Prevel 3D Viewer ===
Contributors: prevel
Tags: 3d viewer, 3d model, glb, stl, woocommerce
Requires at least: 6.7
Tested up to: 7.2
Requires PHP: 7.4
Stable tag: 1.3.7
License: GPLv2 or later
License URI: https://www.gnu.org/licenses/gpl-2.0.html

Show interactive GLB, glTF, STL, OBJ and FBX models on posts, pages and WooCommerce products. No limits, no watermark.

== Description ==

Prevel 3D Viewer puts a 3D model on your page that visitors can rotate, zoom and view in fullscreen, on desktop and on phones. Add it with a block, a shortcode, or straight onto a WooCommerce product page.

Everything below is in the free plugin, with no limit on the number of models or viewers and no branding on your site.

= Formats =

* **GLB and glTF**, including Draco-compressed files. Colours, textures and materials are kept.
* **STL** (binary and ASCII) and **OBJ**, shown in a colour you choose.
* **FBX** (binary and ASCII).

= Where it shows =

* **Block:** add the "3D Viewer" block and choose a file.
* **Shortcode:** `[prevel_3d_viewer id="123"]` shows the model of post 123, `[prevel_3d_viewer url="https://..."]` shows a file directly.
* **Any post, page or product:** a "3D Model" box below the editor holds the file and its options.
* **WooCommerce:** show the model above the product images, below the summary, or instead of the images. Set it for the whole shop or per product.

= Looks and behaviour =

* Height, background, border, corner radius and shadow.
* Auto-rotate with adjustable speed, zoom and pan, fullscreen button, reset view.
* Poster image shown until the model loads, and a starting camera angle per model.
* Light from up to three directions, light colour and strength, soft ground shadow.
* Lazy loading: a model loads only when it scrolls into view, and stops drawing when it leaves the screen.
* Keyboard: + and - zoom, R resets the view.

= Safe uploads =

3D files are allowed in the media library only for users who can upload files, only in the formats you enable, and only when the file content matches its extension. You can also set a size limit for 3D files.

= Pro add-on =

Prevel 3D Viewer Pro is a separate, optional add-on. It adds a model gallery (several models in one viewer, switched with tabs) and a different model for each product variation. The free plugin does not need it and has no locked features.

= Data and privacy =

The plugin stores its settings and the model links of your posts in your own database. It has no tracking and no service of its own, and the libraries it needs (Three.js and its loaders) are included in the plugin.

Model and poster files come from the addresses you enter. If you enter an address on another server, the visitor's browser requests the file from that server, which then sees the visitor's IP address as with any embedded file. Files in your own media library are served by your own site.

== Installation ==

1. Install from Plugins > Add New, or upload the ZIP, and activate.
2. Open the **3D Viewer** menu to see your models and the settings.
3. Upload a 3D file to the media library and add it with the block, the shortcode, or the 3D Model box of a post, page or product.

== Frequently Asked Questions ==

= Which format should I use? =

GLB. It is one file that carries colours and textures, and it loads fastest. Most 3D tools (Blender, SketchUp, Fusion, online converters) can export GLB.

= My .gltf file shows without textures. =

A .gltf file often points to separate .bin and image files. They must sit next to it under the same names, which the media library does not guarantee. Export the model as .glb to avoid this.

= The model is on another domain (CDN, S3) and does not load. =

The browser loads the file from that address, and a file on another domain loads only if that server allows your site with a CORS header (Access-Control-Allow-Origin). Without it the viewer says "The 3D model could not be loaded." Add the header on the file server, or upload the model to your media library.

= The upload is refused. =

Check that the format is enabled in 3D Viewer > Settings > Files, that the file is below both the plugin limit and the server limit (shown on the same screen), and that the file is really what its extension says. A renamed file is refused on purpose.

= Can I place the viewer on a product page with a block theme? =

Yes. In a block theme the viewer is placed above, below or instead of the product gallery block, the same as in a classic theme. You can also add the 3D Viewer block to the single product template yourself; it shows the model of the product being viewed.

= Which shortcode options are there? =

`id`, `url`, `width`, `height`, `background`, `color`, `autorotate`, `autorotate_speed`, `fullscreen`, `zoom`, `pan`, `lazy`, `poster`, `camera_position`, `camera_target`, `controls_position`. The older `[spw_3d_viewer]` shortcode still works.

= Which browsers show the model? =

Every current browser. The viewer needs WebGL 2, which Chrome, Edge, Firefox and Safari 15 or newer have. Where it is missing or turned off, visitors see your poster image with a short message, and the rest of the page works as usual.

= Who can see the model of a private or draft post? =

Only people who can read that post. `[prevel_3d_viewer id="123"]` shows nothing to a visitor while post 123 is a draft, private or scheduled, or while its password has not been entered.

= Does it slow down my pages? =

Scripts load only on pages that show a viewer, and only the loader for the formats on that page. With lazy loading on, a model is fetched when it comes into view.

= Will my data be deleted if I remove the plugin? =

No, unless you turn on "Delete settings and model links when the plugin is deleted" in Settings. Model files in the media library are never deleted.

== Screenshots ==

1. A GLB model on a WooCommerce product page.
2. The model list in the 3D Viewer menu.
3. Viewer, light and file settings.
4. The 3D Model box in the post editor.

== Third-party libraries ==

* Three.js 0.188.0 (MIT), https://github.com/mrdoob/three.js/tree/r188: renderer, OrbitControls, GLTF, STL, OBJ, FBX and Draco loaders.
* fflate 0.8.4 (MIT), https://github.com/101arrowz/fflate: unpacks binary FBX files; part of the FBX loader file.
* Draco decoder (Apache License 2.0), https://github.com/google/draco: the build that comes with Three.js, for Draco-compressed GLB files.
* Urbanist font (SIL Open Font License 1.1), admin screen only.

= Source and build =

The files in `assets/vendor/three/` are built from the official npm package `three` 0.188.0 (https://www.npmjs.com/package/three/v/0.188.0) without changes to the library code. Three.js is published as ES modules only; the build bundles them into plain minified scripts with esbuild. The build script and the locked package versions are in the plugin, in `assets/vendor/three/src/`. To build the same files again, with Node.js:

`cd assets/vendor/three/src`
`npm ci`
`npm run build`

All other scripts and styles of the plugin are shipped as readable source.

== Changelog ==

= 1.3.7 =
* Three.js updated from r147 to 0.188.0, with its loaders, the Draco decoder and fflate (0.8.4). A page still loads only the loader of the format it shows.
* Colours and light stay as they were. Two differences you may see: metal parts in GLB and glTF files are no longer nearly black, and FBX files saved with Z up now stand upright.
* Security: the shortcode and the block no longer show the model, poster or options of a draft, private, scheduled or password-protected post to visitors who cannot read that post.
* The viewer needs WebGL 2. Without it the poster stays visible with a short message.
* The readme states when a file is requested from another server, and where the source and build of the bundled libraries are.

= 1.3.6 =
* Plugins screen: "Get Pro" link next to Settings, and Documentation and Support links in the plugin's row.
* The Pro card on the Help tab has a "Get Pro" button and a link to the full list of Pro features on getprevel.com.

= 1.3.5 =
* The plugin no longer ships Chinese (zh_CN) and Persian (fa_IR) translation files; those languages are left to the translate.wordpress.org teams.
* Indonesian: "Support" now reads "dukungan", as in WordPress and WooCommerce.
* Code comments cleaned up.

= 1.3.4 =
* Translations in all 21 languages follow the WordPress.org glossary and each team's style guide.

= 1.3.3 =
* Dutch and Swedish translations follow the WordPress.org glossary.
* Tested with WooCommerce 11.4.

= 1.3.2 =
* The block follows the Auto-rotate and Rotation speed settings until you change them in the block; "Use the plugin settings" returns to them.
* Auto-rotate stops for good once the visitor drags, pinches or scrolls the model, as the setting says.
* The model can be dragged as soon as it appears, not only after the loading screen has faded.
* The Documentation and Support links in the admin screen open the pages on getprevel.com.

= 1.3.1 =
* A save from an expired page is never silent: the settings, add model and 3D Model box say "This page has expired. Reload and try again." and keep the stored values.
* On product pages the viewer is as wide as the gallery column, in classic and block themes.
* All features are free, with no limit on models or viewers and no "Powered by" link.
* Three.js and every loader now ship inside the plugin; the external CDN option is gone.
* Draco-compressed GLB files and binary FBX files now load.
* Uploads are checked: allowed formats only, content must match the extension, optional size limit. glTF, ASCII STL and GLB uploads that were refused before now work.
* New admin screen with its own menu: models list with search, add model, settings, help with system report.
* Colours now render correctly (sRGB output for Three.js r147).
* The viewer pauses drawing when it is off screen.
* The model gallery and per-variation models moved to the optional Pro add-on. Stored data is kept.

= 1.2.3 =
* Earlier release.

== Upgrade Notice ==

= 1.3.7 =
Security: models of draft, private and password-protected posts are no longer shown to visitors. If a public page shows such a model by post ID, publish that post or use the file's URL. Three.js 0.188.0.

= 1.3.6 =
New links to the documentation, support and Pro plans on the Plugins screen.

= 1.3.5 =
Maintenance release: bundled translation files trimmed.

= 1.3.4 =
Translation fixes in all 21 languages.

= 1.3.3 =
Translation fixes for Dutch and Swedish; tested with WooCommerce 11.4.

= 1.3.2 =
Blocks follow the plugin's Auto-rotate setting, and rotation stops once the visitor touches the model.

= 1.3.1 =
Every feature is free and unlimited. If you used the model gallery or per-variation models, install Prevel 3D Viewer Pro; your stored models are kept.
