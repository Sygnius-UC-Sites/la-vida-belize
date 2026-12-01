<?php

return [
    'roots' => ['assets', 'uploads', 'gallery', 'public/assets', 'front/images', 'front/themes/base/img', 'front/emailer'],
    'excluded_segments' => ['signature', 'signatures', 'rental-agreements', 'rental_agreements', 'agreements', 'private', 'ical', 'booking-enquiries'],
    'operational_columns' => ['rental_aggrement_images', 'rental_aggrement_signature', 'rental_agreement_pdf_path', 'rental_agreement_link', 'image', 'bannerImage'],
    'upload_directory' => 'uploads/media',
    'max_upload_kb' => 10240,
    'max_dimension' => 16000,
    // Scan source, rather than compiled Blade/cache output. Every configured source
    // directory must remain readable or deletion is disabled.
    'reference_roots' => [resource_path('views'), public_path('css'), public_path('js'), public_path('public/css'), public_path('public/js'), public_path('front/css'), public_path('front/design_css'), public_path('front/js'), public_path('front/themes'), public_path('front/emailer')],
    'required_tables' => ['cms', 'properties', 'property_galleries', 'basic_settings', 'attractions'],
    // All textual columns in these tables are checked, including unpublished rows
    // and JSON columns. New columns are covered automatically; new tables must be
    // classified before deletion can proceed.
    'content_tables' => [
        'cms', 'basic_settings', 'properties', 'property_galleries', 'attractions',
        'attraction_categories', 'locations', 'countries', 'states', 'faqs', 'faq_categories',
        'testimonials', 'our_teams', 'property_categories', 'property_category_property',
        'property_amenities', 'property_amenity_groups', 'property_highlights',
        'property_sleep_cards', 'property_amenity_highlights', 'property_rooms',
        'property_room_items', 'property_room_item_images', 'property_spaces',
        'property_reviews', 'email_templetes', 'email_attachments',
        'pms_properties', 'pms_rooms', 'pms_images', 'pms_amenity_groups',
        'pms_amenity_group_items', 'pms_hostaway_data', 'pms_hostfully_data',
        'pms_lodgify_data', 'pms_guesty_data', 'scrape_sources', 'scrape_runs',
        'sliders', 'galleries', 'blogs', 'blog_categories', 'landing_cms', 'seo_pages',
        'direct_booking_benefits', 'our_clients', 'services', 'welcome_packages',
        'check_in_configs', 'newsletters', 'booking_requests', 'contactus_requests',
        'coupons', 'properties_rates_group', 'property_rates', 'property_fees',
        'ical_import_list', 'ical_events', 'payments', 'pms_rates', 'pms_unavailable_dates',
        'pms_bookings', 'pms_calendar', 'pms_calendar_discrepancies', 'scheduled_payments',
        'payment_refunds', 'lodgify_rate_calendar',
    ],
    // Operational tables cannot own website content. Their exclusion is explicit
    // so a newly introduced, unreviewed table fails closed.
    'ignored_tables' => [
        'media_assets', 'migrations', 'users', 'password_resets', 'password_reset_tokens',
        'personal_access_tokens', 'failed_jobs', 'jobs', 'job_batches', 'sessions',
        'cache', 'cache_locks', 'activity_log', 'email_send_log', 'mail_send_log',
        'mail_suppressions', 'mail_health_events', 'ops_runs', 'analytics_purchase_events',
    ],
];
