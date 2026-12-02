USE `online_nomination_demo`;

CREATE TABLE IF NOT EXISTS nomination_documents (
  id INT AUTO_INCREMENT PRIMARY KEY,
  nomination_id INT NOT NULL,
  document_type VARCHAR(40) NOT NULL,
  original_name VARCHAR(255) NOT NULL,
  stored_name VARCHAR(100) NOT NULL,
  mime_type VARCHAR(100) NOT NULL,
  file_size INT UNSIGNED NOT NULL,
  uploaded_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY (nomination_id) REFERENCES nominations(id) ON DELETE CASCADE,
  UNIQUE KEY nomination_document_uq (nomination_id, document_type)
) ENGINE=InnoDB;
