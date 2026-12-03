<?php
defined( 'ABSPATH' ) || exit;

/** Identifiers used for warning assignments, settings and reader cookies. */
final class Read_With_Care_Storage {
    const POST_TYPE = 'read_with_care_warn';
    const META_PREFIX = '_read_with_care_';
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
    const OPTION_SETTINGS = 'read_with_care_settings';
    const OPTION_INSTALLED = 'read_with_care_installed';
    const OPTION_SCHEMA_VERSION = 'read_with_care_schema_version';
    const OPTION_POLICY_EPOCH = 'read_with_care_policy_epoch';
    const OPTION_MEDIA_INDEX = 'read_with_care_media_index';
    const COOKIE = 'read_with_care_grants';
    const AGE_COOKIE = 'read_with_care_age';
    const CSRF = 'read_with_care_browser';
    const SIGNING_NAMESPACE = '|read-with-care|';
}
