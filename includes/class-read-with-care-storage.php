<?php
defined( 'ABSPATH' ) || exit;

/** Identifiers used for warning assignments, settings and reader cookies. */
// Existing installations keep using the rows that protect their posts. New sites
// and sites already on the renamed schema use the current identifiers.
define( 'READ_WITH_CARE_STORAGE_PREFIX',
    ! get_option( 'read_with_care_installed' ) && ! get_option( 'read_with_care_schema_version' )
    && ( get_option( 'avela_installed' ) || get_option( 'avela_schema_version' ) ) ? 'avela' : 'read_with_care' );

final class Read_With_Care_Storage {
    const POST_TYPE = 'avela' === READ_WITH_CARE_STORAGE_PREFIX ? 'avela_warning' : 'read_with_care_warn';
    const META_PREFIX = '_' . READ_WITH_CARE_STORAGE_PREFIX . '_';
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
    const OPTION_SETTINGS = READ_WITH_CARE_STORAGE_PREFIX . '_settings';
    const OPTION_INSTALLED = READ_WITH_CARE_STORAGE_PREFIX . '_installed';
    const OPTION_SCHEMA_VERSION = READ_WITH_CARE_STORAGE_PREFIX . '_schema_version';
    const OPTION_POLICY_EPOCH = READ_WITH_CARE_STORAGE_PREFIX . '_policy_epoch';
    const OPTION_MEDIA_INDEX = READ_WITH_CARE_STORAGE_PREFIX . '_media_index';
    const COOKIE = 'read_with_care_grants';
    const AGE_COOKIE = 'read_with_care_age';
    const CSRF = 'read_with_care_browser';
    const SIGNING_NAMESPACE = '|read-with-care|';
}
