# Liberty security notes

## Direct HTTP access

The entire `includes/` subtree is private implementation material. The
package-level `.htaccess` denies Apache access recursively and explicitly
protects both `.htaccess` and `web.config`. The package-level `web.config`
denies all IIS users.

Nginx and Caddy do not consume directory-local access files. Their site
configuration must deny any URI path segment named `includes`:

### Nginx

```nginx
location ~ (^|/)includes(?:/|$) {
    deny all;
    return 403;
}
```

### Caddy

```caddyfile
@packageIncludes path_regexp packageIncludes (^|/)includes(?:/|$)
respond @packageIncludes 403
```

After deployment, request a known file beneath this package's `includes/`
directory and require HTTP 403 or 404. A PHP 500 response is a failure because
it proves that the server executed a directly requested implementation file.

## Application trust boundaries

- Request, cookie, header, upload, webhook, and API data are untrusted.
- The content-list include constructs its public filters explicitly. Query structure and service options belong in caller-supplied list hashes.
- Authentication does not imply authorization.
- Content-level access can be stricter than a global package permission.
- Identifiers must be validated before use in SQL, paths, redirects, or object
  construction.
- Secrets and credentials must remain in protected configuration, never in
  templates, responses, logs, or these documents.
- File operations must use validated storage helpers and must prevent traversal.
- The Plugins page (activate, reset) and plugin settings (`admin/plugins.php?settings=<guid>`) save only with a valid ticket. Several of them (`ffmpeg_path`, `mp4box_path`, `lame_path`, `mplayer_path`, `mwconvert_path`, lame options) are passed to `shell_exec()`, so a forged admin form post would otherwise become command execution.
- `download_file.php` requires view permission on the parent object, then `LibertyMime::canDownloadOriginal()`: the original file goes to administrators, holders of the content's admin permission, the content owner and the attachment owner. Other viewers get an image original only when `liberty_original_image` is on, and any other file only when the content type is listed in `liberty_public_download_types` (Liberty settings; default `bitpage,bitblogpost,bitarticle`). `mime_default_download` reads `last_modified` when the load set it, and otherwise uses the source file's mtime. The bitfile storage load sets that key when the file is present. Files under the storage URL are outside this check when the web server serves them directly.
- Attachment loads set `original_url` (`LibertyMime::getOriginalUrl()`): the storage URL for images, `download_url` for everything else. Templates link the original file through `original_url`, falling back to `source_url` for legacy storage rows, so non-image originals pass the download check. `view_file.php` sets `original` from `canDownloadOriginal()`, and the metadata block links the file name only when that flag is set.
- `LibertyMime::store()` never takes a file, owner, attachment or destination from a request. `mimeplugin[<guid>]` rows are form fields: `cleanPluginFormRow()` keeps plain values and drops nested hashes and derived keys (`upload`, `user_id`, `attachment_id`, `dest_*`, `tmp_name`, `copy_file`, ...), and only active mime plugins are called. `plugin[<attachment_id>][<guid>]` reaches only attachments of the content being stored, and `thumbnail` is a boolean.
- `mime_default_verify()` stores a source only when it is a PHP upload or lies in storage or a temp directory (`LibertyMime::isAllowedSourceFile()`, never a `templates_c` file); a preset `dest_branch` must sit in the owner's branch (`isUserStorageBranch()`); `dest_file` is ignored; a replaced `attachment_id` must belong to the row's owner or to the content being stored. `liberty_process_generic()` refuses a destination with a `..` segment.

## Package boundary

Does not define application-specific content types; packages register handlers and extend Liberty classes.
