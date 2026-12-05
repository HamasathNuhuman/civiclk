CREATE TABLE IF NOT EXISTS question_mappings (
    question_id VARCHAR(32) PRIMARY KEY,
    source_fingerprint CHAR(64) NOT NULL,
    mapping_json TEXT NOT NULL,
    FOREIGN KEY (question_id) REFERENCES questions (question_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_mappings (
    document_id VARCHAR(32) PRIMARY KEY,
    source_fingerprint CHAR(64) NOT NULL,
    mapping_json TEXT NOT NULL,
    FOREIGN KEY (document_id) REFERENCES documents (document_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS document_guidance_mappings (
    document_id VARCHAR(32) NOT NULL,
    guidance_id VARCHAR(32) NOT NULL,
    source_fingerprint CHAR(64) NOT NULL,
    PRIMARY KEY (document_id, guidance_id),
    FOREIGN KEY (document_id) REFERENCES documents (document_id),
    FOREIGN KEY (guidance_id) REFERENCES missing_guidance (guidance_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
