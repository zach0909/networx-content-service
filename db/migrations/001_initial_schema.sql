SET NAMES utf8mb4;

CREATE TABLE authors (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(255)    NOT NULL,
    photo_url  VARCHAR(1024)   NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;


CREATE TABLE industries (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(255)    NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_industries_name (name)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;


CREATE TABLE contractors (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    name       VARCHAR(255)    NOT NULL,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;


CREATE TABLE content (
    id                BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    type              ENUM ('article', 'blog_post', 'experience', 'cost_guide') NOT NULL,
    title             VARCHAR(255)    NOT NULL,
    body              MEDIUMTEXT      NULL,
    author_id         BIGINT UNSIGNED NOT NULL,
    status            ENUM ('draft', 'published') NOT NULL DEFAULT 'draft',
    current_slug      VARCHAR(200)    NULL,
    meta_data         JSON            NULL,
    published_at      DATETIME        NULL,
    created_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at        TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    deleted_at        DATETIME        NULL,

    PRIMARY KEY (id),
    CONSTRAINT fk_content_author FOREIGN KEY (author_id) REFERENCES authors (id),
    KEY idx_content_listing (status, deleted_at, published_at)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;


CREATE TABLE content_slugs (
    id         BIGINT UNSIGNED NOT NULL AUTO_INCREMENT,
    content_id BIGINT UNSIGNED NOT NULL,
    type       ENUM ('article', 'blog_post', 'experience', 'cost_guide') NOT NULL,
    slug       VARCHAR(200)    NOT NULL,
    enabled TINYINT(1)      NOT NULL DEFAULT 1,
    created_at TIMESTAMP       NOT NULL DEFAULT CURRENT_TIMESTAMP,

    PRIMARY KEY (id),
    UNIQUE KEY uq_content_slugs_type_slug (type, slug),
    KEY idx_content_slugs_content_current (content_id, enabled),

    CONSTRAINT fk_content_slugs_content
        FOREIGN KEY (content_id) REFERENCES content (id) ON DELETE CASCADE
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;


CREATE TABLE blog_post_details (
    content_id  BIGINT UNSIGNED NOT NULL,
    industry_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (content_id),
    KEY idx_blog_post_details_industry (industry_id),
    CONSTRAINT fk_blog_post_details_content
        FOREIGN KEY (content_id) REFERENCES content (id) ON DELETE CASCADE,
    CONSTRAINT fk_blog_post_details_industry
        FOREIGN KEY (industry_id) REFERENCES industries (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;


CREATE TABLE experience_details (
    content_id    BIGINT UNSIGNED NOT NULL,
    contractor_id BIGINT UNSIGNED NOT NULL,
    PRIMARY KEY (content_id),
    KEY idx_experience_details_contractor (contractor_id),
    CONSTRAINT fk_experience_details_content
        FOREIGN KEY (content_id) REFERENCES content (id) ON DELETE CASCADE,
    CONSTRAINT fk_experience_details_contractor
        FOREIGN KEY (contractor_id) REFERENCES contractors (id)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;


CREATE TABLE cost_guide_details (
    content_id BIGINT UNSIGNED NOT NULL,
    min_cost   DECIMAL(10, 2)  NOT NULL,
    max_cost   DECIMAL(10, 2)  NOT NULL,
    PRIMARY KEY (content_id),
    CONSTRAINT fk_cost_guide_details_content
        FOREIGN KEY (content_id) REFERENCES content (id) ON DELETE CASCADE,
    CONSTRAINT chk_cost_guide_range CHECK (min_cost <= max_cost),
    CONSTRAINT chk_cost_guide_non_negative CHECK (min_cost >= 0)
) ENGINE = InnoDB DEFAULT CHARSET = utf8mb4 COLLATE = utf8mb4_0900_ai_ci;
