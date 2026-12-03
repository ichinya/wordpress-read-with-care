<?php
defined( 'ABSPATH' ) || exit;

/** Persistent identifiers shared with the first public release. Keep assignments and signed consent valid across updates. */
final class Read_With_Care_Storage {
    const POST_TYPE = 'avela_warning';
    const META_PREFIX = '_avela_';
    const META_WARNING = self::META_PREFIX . 'warning';
    const META_TEASER = self::META_PREFIX . 'teaser';
    const META_ADULT = self::META_PREFIX . 'adult';
    const META_REVISION = self::META_PREFIX . 'revision';
    const META_HEADING = self::META_PREFIX . 'heading';
    const META_CONFIRM = self::META_PREFIX . 'confirm';
    const META_EXIT_LABEL = self::META_PREFIX . 'exit_label';
    const META_EXIT_URL = self::META_PREFIX . 'exit_url';
    const META_MEDIA_INDEX = self::META_PREFIX . 'media_index';
    const META_MEDIA_DIRTY = self::META_PREFIX . 'media_dirty';
    const META_MEDIA_REVISION = self::META_PREFIX . 'media_revision';
    const OPTION_SETTINGS = 'avela_settings';
    const OPTION_INSTALLED = 'avela_installed';
    const OPTION_SCHEMA_VERSION = 'avela_schema_version';
    const OPTION_POLICY_EPOCH = 'avela_policy_epoch';
    const OPTION_MEDIA_INDEX = 'avela_media_index';
    const COOKIE = 'read_with_care_grants';
    const AGE_COOKIE = 'read_with_care_age';
    const CSRF = 'read_with_care_browser';
    const SIGNING_NAMESPACE = '|avela-v2|';
}
