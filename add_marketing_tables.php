<?php
require_once 'includes/db.php';

try {
    // Marketing Reports Main Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS marketing_reports (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_id INT NOT NULL,
            report_type ENUM('seo', 'social_media', 'ppc') NOT NULL,
            report_date DATE NOT NULL,
            week_start DATE NOT NULL,
            week_end DATE NOT NULL,
            created_by INT NOT NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id),
            FOREIGN KEY (created_by) REFERENCES users(id),
            UNIQUE KEY unique_client_report (client_id, report_type, week_start)
        )
    ");

    // SEO Keywords Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS seo_keywords (
            id INT AUTO_INCREMENT PRIMARY KEY,
            marketing_report_id INT NOT NULL,
            keyword VARCHAR(255) NOT NULL,
            current_rank INT,
            previous_rank INT,
            rank_change INT GENERATED ALWAYS AS (previous_rank - current_rank) STORED,
            search_volume INT,
            competition_level ENUM('low', 'medium', 'high') DEFAULT 'medium',
            target_url VARCHAR(500),
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (marketing_report_id) REFERENCES marketing_reports(id) ON DELETE CASCADE,
            UNIQUE KEY unique_keyword_report (marketing_report_id, keyword)
        )
    ");

    // Social Media Metrics Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS social_media_metrics (
            id INT AUTO_INCREMENT PRIMARY KEY,
            marketing_report_id INT NOT NULL,
            platform ENUM('facebook', 'instagram', 'linkedin', 'twitter', 'youtube', 'tiktok', 'pinterest') NOT NULL,
            followers_count INT DEFAULT 0,
            followers_change INT DEFAULT 0,
            posts_count INT DEFAULT 0,
            engagement_rate DECIMAL(5,2) DEFAULT 0.00,
            likes_count INT DEFAULT 0,
            shares_count INT DEFAULT 0,
            comments_count INT DEFAULT 0,
            reach_count INT DEFAULT 0,
            impressions_count INT DEFAULT 0,
            clicks_count INT DEFAULT 0,
            top_performing_post TEXT,
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (marketing_report_id) REFERENCES marketing_reports(id) ON DELETE CASCADE,
            UNIQUE KEY unique_platform_report (marketing_report_id, platform)
        )
    ");

    // PPC Campaigns Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS ppc_campaigns (
            id INT AUTO_INCREMENT PRIMARY KEY,
            marketing_report_id INT NOT NULL,
            campaign_name VARCHAR(255) NOT NULL,
            platform ENUM('google_ads', 'facebook_ads', 'linkedin_ads', 'twitter_ads', 'bing_ads') NOT NULL,
            status ENUM('active', 'paused', 'completed') DEFAULT 'active',
            budget DECIMAL(10,2) DEFAULT 0.00,
            spend DECIMAL(10,2) DEFAULT 0.00,
            impressions INT DEFAULT 0,
            clicks INT DEFAULT 0,
            ctr DECIMAL(5,2) DEFAULT 0.00,
            cpc DECIMAL(5,2) DEFAULT 0.00,
            conversions INT DEFAULT 0,
            conversion_rate DECIMAL(5,2) DEFAULT 0.00,
            cost_per_conversion DECIMAL(5,2) DEFAULT 0.00,
            roas DECIMAL(5,2) DEFAULT 0.00,
            top_keywords TEXT,
            notes TEXT,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (marketing_report_id) REFERENCES marketing_reports(id) ON DELETE CASCADE
        )
    ");

    // Google Search Console Settings Table
    $pdo->exec("
        CREATE TABLE IF NOT EXISTS gsc_settings (
            id INT AUTO_INCREMENT PRIMARY KEY,
            client_id INT NOT NULL,
            property_url VARCHAR(500) NOT NULL,
            service_account_json TEXT NOT NULL,
            is_active BOOLEAN DEFAULT TRUE,
            last_sync TIMESTAMP NULL,
            created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
            updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            FOREIGN KEY (client_id) REFERENCES clients(id),
            UNIQUE KEY unique_client_property (client_id, property_url)
        )
    ");

    echo "Marketing reports tables created successfully!\n";

} catch (PDOException $e) {
    echo "Error creating tables: " . $e->getMessage() . "\n";
}
?>