CREATE TABLE IF NOT EXISTS rule_mappings (
    rule_id VARCHAR(32) PRIMARY KEY,
    source_fingerprint CHAR(64) NOT NULL,
    mapping_json TEXT NOT NULL,
    FOREIGN KEY (rule_id) REFERENCES eligibility_rules (rule_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
