CREATE TABLE IF NOT EXISTS services (
    service_id VARCHAR(32) PRIMARY KEY,
    sort_order INT UNSIGNED NOT NULL,
    service_name TEXT NOT NULL,
    responsible_department TEXT NOT NULL,
    description TEXT NOT NULL,
    official_homepage_url TEXT NOT NULL,
    source_type TEXT NOT NULL,
    verification_notes TEXT NOT NULL,
    last_verified_date VARCHAR(64) NOT NULL,
    UNIQUE KEY services_order (sort_order)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS subcategories (
    subcategory_id VARCHAR(32) PRIMARY KEY,
    service_id VARCHAR(32) NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    subcategory_name TEXT NOT NULL,
    description TEXT NOT NULL,
    eligibility_summary TEXT NOT NULL,
    source_reference TEXT NOT NULL,
    verification_status TEXT NOT NULL,
    verification_notes TEXT NOT NULL,
    last_verified_date VARCHAR(64) NOT NULL,
    source_url TEXT NOT NULL,
    UNIQUE KEY subcategories_order (sort_order),
    FOREIGN KEY (service_id) REFERENCES services (service_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS documents (
    document_id VARCHAR(32) PRIMARY KEY,
    subcategory_id VARCHAR(32) NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    document_name TEXT NOT NULL,
    mandatory_status TEXT NOT NULL,
    applies_when TEXT NOT NULL,
    instructions_and_conditions TEXT NOT NULL,
    source_reference TEXT NOT NULL,
    verification_status TEXT NOT NULL,
    last_verified_date VARCHAR(64) NOT NULL,
    source_url TEXT NOT NULL,
    UNIQUE KEY documents_order (sort_order),
    FOREIGN KEY (subcategory_id) REFERENCES subcategories (subcategory_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS eligibility_rules (
    rule_id VARCHAR(32) PRIMARY KEY,
    subcategory_id VARCHAR(32) NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    rule_name TEXT NOT NULL,
    condition_logic TEXT NOT NULL,
    positive_outcome TEXT NOT NULL,
    limitations_or_follow_up TEXT NOT NULL,
    source_reference TEXT NOT NULL,
    verification_status TEXT NOT NULL,
    last_verified_date VARCHAR(64) NOT NULL,
    source_url TEXT NOT NULL,
    UNIQUE KEY eligibility_rules_order (sort_order),
    FOREIGN KEY (subcategory_id) REFERENCES subcategories (subcategory_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS questions (
    question_id VARCHAR(32) PRIMARY KEY,
    subcategory_id VARCHAR(32) NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    question_text TEXT NOT NULL,
    answer_type TEXT NOT NULL,
    `options` TEXT NOT NULL,
    `required` TEXT NOT NULL,
    display_condition TEXT NOT NULL,
    purpose TEXT NOT NULL,
    source_reference TEXT NOT NULL,
    last_verified_date VARCHAR(64) NOT NULL,
    source_url TEXT NOT NULL,
    UNIQUE KEY questions_order (sort_order),
    FOREIGN KEY (subcategory_id) REFERENCES subcategories (subcategory_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS missing_guidance (
    guidance_id VARCHAR(32) PRIMARY KEY,
    subcategory_id VARCHAR(32) NOT NULL,
    sort_order INT UNSIGNED NOT NULL,
    missing_item_or_scenario TEXT NOT NULL,
    customer_guidance TEXT NOT NULL,
    where_to_obtain_or_next_step TEXT NOT NULL,
    source_reference TEXT NOT NULL,
    verification_status TEXT NOT NULL,
    last_verified_date VARCHAR(64) NOT NULL,
    source_url TEXT NOT NULL,
    UNIQUE KEY missing_guidance_order (sort_order),
    FOREIGN KEY (subcategory_id) REFERENCES subcategories (subcategory_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
