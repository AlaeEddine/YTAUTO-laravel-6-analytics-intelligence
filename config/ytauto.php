<?php

/**
 * YTautomation L6 - configuration Google Analytics x2 + comportements L6.
 *
 * REGLE (master prompt §5) : L6 utilise DEUX NOUVEAUX projets Google Cloud
 * (Analytics FR / Analytics AR), totalement separes des deux projets
 * d'upload L4. Jamais de reutilisation des credentials/tokens L4, jamais de
 * consommation du quota des projets d'upload.
 */

return [

    /*
    |----------------------------------------------------------------------
    | Les DEUX projets Google Cloud Analytics (nouveaux, independants)
    |----------------------------------------------------------------------
    */

    'google_projects' => [

        'fr' => [
            'project_id' => env('YOUTUBE_ANALYTICS_FR_PROJECT_ID'),
            'client_id' => env('YOUTUBE_ANALYTICS_FR_CLIENT_ID'),
            'client_secret' => env('YOUTUBE_ANALYTICS_FR_CLIENT_SECRET'),
            // Channel business reel lu depuis l4_channels (code=fr) :
            // youtube_channel_id est repris de la table L4, jamais invente.
            'channel_code' => 'fr',
        ],

        'ar' => [
            'project_id' => env('YOUTUBE_ANALYTICS_AR_PROJECT_ID'),
            'client_id' => env('YOUTUBE_ANALYTICS_AR_CLIENT_ID'),
            'client_secret' => env('YOUTUBE_ANALYTICS_AR_CLIENT_SECRET'),
            'channel_code' => 'ar',
        ],
    ],

    /*
    |----------------------------------------------------------------------
    | OAuth Google (web-server flow documente)
    |----------------------------------------------------------------------
    */

    'oauth' => [
        'scope' => 'https://www.googleapis.com/auth/yt-analytics.readonly',
        'auth_url' => 'https://accounts.google.com/o/oauth2/v2/auth',
        'token_url' => 'https://oauth2.googleapis.com/token',
        'revoke_url' => 'https://oauth2.googleapis.com/revoke',
        'access_type' => 'offline',
        'prompt' => 'consent',
    ],

    /*
    |----------------------------------------------------------------------
    | Endpoints YouTube (audit 2026-11)
    |----------------------------------------------------------------------
    */

    'youtube' => [
        'analytics_reports' => 'https://youtubeanalytics.googleapis.com/v2/reports',
        'reporting_base' => 'https://youtubereporting.googleapis.com/v1',
        // Report types de portee documentes (impressions miniatures + CTR).
        'reporting_reach_types' => ['channel_reach_basic_a1', 'channel_reach_combined_a1'],
        // Rapports Reporting additionnels documentes (activite journaliere).
        'reporting_activity_types' => ['channel_basic_a3', 'channel_traffic_source_a3', 'channel_device_os_a3'],
    ],

    /*
    |----------------------------------------------------------------------
    | Synchronisation analytics
    |----------------------------------------------------------------------
    */

    /*
    |----------------------------------------------------------------------
    | Boucle d'amelioration continue (shadow -> suggestion -> approbation)
    |----------------------------------------------------------------------
    | L6_ENABLED autorise uniquement apply/rollback. Le GET /api/v1/strategies
    | reste lisible en shadow mode pour que L2 puisse recevoir sans appliquer.
    | Les lectures, synchronisations et analyses restent disponibles même
    | lorsque le drapeau est faux : L6 ne modifie jamais L1-L5 de toute
    | façon. L6_AUTO_APPLY est UNIQUEMENT autorisé après la période
    | d'observation `shadow_mode_days` et ne marque qu'un état L6 interne
    | « prêt pour export » ; il ne publie rien et n'écrit pas dans L2/L3/L4.
    */
    'features' => [
        'enabled' => (bool) env('L6_ENABLED', false),
        'auto_apply' => (bool) env('L6_AUTO_APPLY', false),
        'shadow_mode_days' => max(1, (int) env('L6_SHADOW_MODE_DAYS', 14)),
        'export_limit' => max(1, min(500, (int) env('L6_EXPORT_LIMIT', 200))),
    ],

    'sync' => [
        'snapshot_interval_minutes' => max(15, (int) env('L6_SNAPSHOT_INTERVAL_MINUTES', 60)),
        'retention_after_hours' => 12,        // courbes de retention stables
        'device_after_hours' => 12,
        'reporting_poll_minutes' => max(30, (int) env('L6_REPORTING_POLL_MINUTES', 60)),
        'backfill_days' => 30,                 // periode initiale de rattrapage
        'history_window_days' => 180,           // fenetre maximale consultee
        'learning_interval_minutes' => max(60, (int) env('L6_LEARNING_INTERVAL_MINUTES', 360)),
        'export_poll_minutes' => max(15, (int) env('L6_EXPORT_POLL_MINUTES', 30)),
        'asset_analysis_interval_minutes' => max(60, (int) env('L6_ASSET_ANALYSIS_INTERVAL_MINUTES', 180)),
        'strategy_eval_interval_minutes' => max(60, (int) env('L6_STRATEGY_EVAL_INTERVAL_MINUTES', 360)),
        'strategy_apply_interval_minutes' => max(60, (int) env('L6_STRATEGY_APPLY_INTERVAL_MINUTES', 360)),
    ],

    /*
    |----------------------------------------------------------------------
    | Quotas par projet Analytics (compteur + circuit breaker)
    |----------------------------------------------------------------------
    */

    'quota' => [
        'daily_units_per_project' => (int) env('L6_DAILY_UNITS_PER_PROJECT', 5000),
        'soft_stop_ratio' => 0.85,  // arret controle a 85% de l'allocation
        '429_backoff_seconds' => 600,
    ],

    /*
    |----------------------------------------------------------------------
    | Contrat de lecture L1-L5 (SELECT uniquement)
    |----------------------------------------------------------------------
    */

    'read_contract' => [
        'l4_uploads' => ['id', 'channel_id', 'narration_job_id', 'language', 'title',
            'youtube_video_id', 'youtube_url', 'published_at', 'thumbnail_path_l3', 'status'],
        'l4_channels' => ['id', 'code', 'label', 'youtube_channel_id', 'is_active'],
        'l4_analytics_snapshots' => ['upload_id', 'captured_on', 'views', 'likes', 'comments'],
        'narration_jobs' => ['id', 'source_ref', 'title', 'language', 'voice', 'avatar',
            'text', 'youtube_title', 'youtube_tags', 'meta', 'duration_seconds_hint'],
        'pipeline_runs' => ['id', 'source_id', 'source_table', 'variant', 'category',
            'editorial_config_id', 'llm_provider_id', 'source_snapshot', 'status'],
        'generated_scripts' => ['id', 'run_id', 'language', 'title', 'body',
            'estimated_duration_minutes', 'validation_report'],
        'job_offers' => ['id', 'title', 'category_hint' => 'title', 'company', 'location',
            'salary_min', 'salary_max', 'contract_type', 'experience'],
    ],

    /*
    |----------------------------------------------------------------------
    | Apprentissage continu
    |----------------------------------------------------------------------
    */

    'learning' => [
        // Tailles d'echantillon minimales avant toute conclusion (§8.2/§8.3).
        'min_sample_videos' => (int) env('L6_MIN_SAMPLE_VIDEOS', 8),
        'min_sample_days' => 14,
        // Scores versionnes (§7.12).
        'score_version' => '1.0',
        // Confiance minimale pour proposer une recommandation.
        'min_confidence' => 0.6,
    ],

    /*
    |----------------------------------------------------------------------
    | Analyses d'images (miniatures / qualite mobile)
    |----------------------------------------------------------------------
    */

    'thumbnails' => [
        'downscale_targets' => [[320, 180], [160, 90]],   // simulation petits ecrans
        'min_edge_contrast' => 45,     // seuil de contraste RMS (0-255)
        'min_text_height_ratio' => 0.045, // hauteur de texte estimee / hauteur
        'ocr_binary' => env('L6_OCR_BINARY', 'tesseract'), // OPTIONNEL : detecte, jamais suppose
        'ffprobe_binary' => env('L6_FFPROBE_BINARY', 'ffprobe'), // OPTIONNEL
    ],

    /*
    |----------------------------------------------------------------------
    | Integration L6 -> L2 (contrat additif, desactivee par defaut)
    |----------------------------------------------------------------------
    | L'export GET reste strictement identique : les en-tetes de signature
    | ne sont ajoutes que si un secret est configure. Le retour L2 -> L6
    | ecrit UNIQUEMENT dans l6_strategy_feedback et ne change jamais le
    | statut metier d'une recommandation.
    */
    'integration' => [
        'export_secret' => (string) env('L6_EXPORT_SECRET', ''),
        'export_signature_ttl_seconds' => max(30, min(3600, (int) env('L6_EXPORT_SIGNATURE_TTL', 300))),
        'status_token' => (string) env('L6_STATUS_TOKEN', ''),
        'feedback' => [
            'enabled' => (bool) env('L6_FEEDBACK_ENABLED', false),
            'require_signature' => (bool) env('L6_FEEDBACK_REQUIRE_SIGNATURE', true),
            'secret' => (string) env('L6_FEEDBACK_SECRET', ''),
            'max_body_kb' => max(1, min(1024, (int) env('L6_FEEDBACK_MAX_BODY_KB', 128))),
            'timestamp_ttl_seconds' => max(30, min(3600, (int) env('L6_FEEDBACK_SIGNATURE_TTL', 300))),
        ],
        'attribution_ingest' => [
            'enabled' => (bool) env('L6_ATTRIBUTION_INGEST_ENABLED', false),
            'require_signature' => (bool) env('L6_ATTRIBUTION_INGEST_REQUIRE_SIGNATURE', true),
            'secret' => (string) env('L6_ATTRIBUTION_INGEST_SECRET', ''),
            'max_body_kb' => max(1, min(1024, (int) env('L6_ATTRIBUTION_INGEST_MAX_BODY_KB', 128))),
            'timestamp_ttl_seconds' => max(30, min(3600, (int) env('L6_ATTRIBUTION_INGEST_SIGNATURE_TTL', 300))),
        ],
    ],

    /*
    |----------------------------------------------------------------------
    | Garde d'ecriture DB (l6_* uniquement)
    |----------------------------------------------------------------------
    */

    'write_guard' => env('L6_WRITE_GUARD', 'block'),

    'table_prefix' => 'l6_',
];
