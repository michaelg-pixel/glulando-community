# 🗄️ Datenbank Schema

## Core Tables

### users
```sql
CREATE TABLE users (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    email VARCHAR(255) NOT NULL,
    password VARCHAR(255),
    name VARCHAR(255),
    access_level ENUM('free','member','premium'),
    created_at TIMESTAMP,
    INDEX idx_tenant (tenant_id),
    UNIQUE KEY unique_email (tenant_id, email)
);
```

### posts (Community Feed)
```sql
CREATE TABLE posts (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    user_id BIGINT NOT NULL,
    content TEXT,
    media_url VARCHAR(500),
    likes_count INT DEFAULT 0,
    comments_count INT DEFAULT 0,
    created_at TIMESTAMP,
    INDEX idx_tenant_user (tenant_id, user_id)
);
```

### courses
```sql
CREATE TABLE courses (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    title VARCHAR(255),
    description TEXT,
    video_ids JSON,
    status ENUM('draft','published'),
    created_at TIMESTAMP
);
```

### webinars
```sql
CREATE TABLE webinars (
    id BIGINT PRIMARY KEY AUTO_INCREMENT,
    tenant_id BIGINT NOT NULL,
    title VARCHAR(255),
    video_url VARCHAR(500),
    scheduled_at TIMESTAMP,
    status ENUM('upcoming','live','ended'),
    created_at TIMESTAMP
);
```

Vollständiges Schema: Siehe [migrations/](../../database/migrations/)
