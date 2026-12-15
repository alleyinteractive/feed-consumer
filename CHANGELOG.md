# Changelog

All notable changes to `Feed Consumer` will be documented in this file.

## v1.5.0 - 2026-12-15

- Test against PHP 8.6.
- Fix feeds using the option loader failing with a `TypeError` when run.
- Fix the `feed_consumer_transformed_data` filter having no effect: the runner now passes the filtered data to the loader, and the transformer's `data()` is only called once per run. Custom loaders that extend `Feed_Consumer\Loader\Loader` should read data from `$this->get_transformed_data()` instead of `$this->transformer->data()` to receive the filtered data; existing loaders keep working as before. Loaders that only implement the `Loader` contract can opt in via the new `Feed_Consumer\Contracts\With_Transformed_Data` interface.
- **Breaking:** The `feed_consumer` post type now uses its own `feed_consumer` capability type (`edit_feed_consumers`, `publish_feed_consumers`, and so on), granted by default only to users who can `manage_options`. Authors and editors can no longer create, edit or publish feeds.

  Grant the capabilities to a role, or restore the previous `post` capabilities with:

  ```php
  add_filter( 'register_post_type_args', fn ( $args, $type ) => 'feed_consumer' === $type ? [ ...$args, 'capability_type' => 'post' ] : $args, 10, 2 );
  ```

- **Breaking:** Feed requests now set `reject_unsafe_urls`, so feeds on local or private network hosts are refused.

  Allow trusted internal hosts with the `http_request_host_is_external` filter, or restore the previous behavior with:

  ```php
  add_action( 'feed_consumer_pre_feed_fetch', fn ( $request ) => $request->with_options( [ 'reject_unsafe_urls' => false ] ) );
  ```

- **Breaking:** Saving a feed now requires the user to be able to create content the way the feed will. They need permission to create posts in the Post Loader's post type, to publish them if the feed's post status is anything other than `draft` or `pending`, and to `upload_files` if the feed ingests featured images or sideloads images. Otherwise the save is refused with an explanation.

  Restore the previous behavior with:

  ```php
  remove_action( 'pre_post_update', [ \Feed_Consumer\Settings::instance(), 'prevent_unauthorized_save' ] );
  ```

- A feed whose saved settings go beyond the current user's permissions shows a notice explaining why and disables its Save Draft and Publish/Update buttons and its Quick Edit link. That user can no longer save it or run it with "Run Feed Now". For example, on a multisite where only super admins can create posts of a post type, a site admin can't change a feed that loads into it.
- The Post Loader's Post Type select disables post types the current user can't create, and labels post types they can create but not publish.
- The "Ingest Featured Images from the Feed" and "Sideload images" checkboxes are disabled for users who can't `upload_files`.
- The feed debug meta box is shown only to users who can `manage_options`.
- Add an "Import to post meta" repeater to the JSON, XML, and RSS transformers that stores the value at a path or XPath in a chosen post meta key.

## v1.4.0 - 2026-11-06

- Require PHP 8.3 or newer and test against PHP 8.3 through 8.5 and WordPress 7.1.
- Removes typehints on first args of filter callbacks in Byline Manager integration.
- Restrict the `feed_consumer` post type to the admin area by default (`public` and `show_in_rest` now `false`) so feed configuration posts no longer leak into search results or to the REST API.

## v1.3.0

- Add feed locking.
- Add "Run Feed Now" button to admin.

## v1.2.1

- Bump `alleyinteractive/wp-block-converter` dependency to v1.8.2.

## v1.2.0

- Store new meta key for last successful run time.
- Add feed_consumer_feed_termination action after feed is finished running.
- Last run time now uses time instead of current_time.

## v1.1.1

- Fix timezone issue when displaying next feed run time.

## v1.1.0

- Bump minimum requirement to PHP 8.2.
- Allow opt-in sideloading of images for XML/RSS/JSON transformers.

## v1.0.2

- Reschedule feeds and record their last run time regardless of the outcome of the feed execution.

## v1.0.1

- Re-issuing release for an underlying update to [wp-block-converter](https://github.com/alleyinteractive/wp-block-converter/releases/tag/v1.5.0).
## v1.0.0

### Changed

- Imported images with the `Post_Loader` are properly attached to the parent post.
- RSS Transformer will use `content:encoded` first and then fallback to `description` if `content:encoded` is not available.
- Bumps minimum requirement to PHP 8.1.

## v0.1.2 - 2023-05-16

- Require `mantle-framework/http-client`.

## v0.1.1 - 2023-05-12

- Upgrades to WordPress 6.2
- Post Type Select Filter by @nikkifurls

## v0.1.0 - 2022

- Initial release
