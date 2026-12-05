CREATE TABLE IF NOT EXISTS chat_sessions (
    token_hash CHAR(64) CHARACTER SET ascii COLLATE ascii_bin PRIMARY KEY,
    subcategory_id VARCHAR(32) NOT NULL,
    question_answers TEXT NOT NULL,
    document_answers TEXT NOT NULL,
    conversation_history LONGTEXT NOT NULL,
    last_active_at DATETIME NOT NULL,
    INDEX chat_sessions_expiry (last_active_at),
    FOREIGN KEY (subcategory_id) REFERENCES subcategories (subcategory_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
