CREATE DATABASE IF NOT EXISTS campuspulse_db;
USE campuspulse_db;

-- 1. Users (Students & Admins)
CREATE TABLE users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_code VARCHAR(30) UNIQUE NOT NULL,
    name VARCHAR(100) NOT NULL,
    email VARCHAR(120) UNIQUE NOT NULL,
    password_hash VARCHAR(255) NOT NULL,
    role ENUM('student', 'admin') DEFAULT 'student',
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);

-- 2. Departments & SLA Targets
CREATE TABLE departments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(80) NOT NULL,
    routed_category VARCHAR(50) UNIQUE NOT NULL,
    target_sla_hours INT DEFAULT 24
);

-- 3. Complaints (Feed Status Posts + SAC/NAC Location)
CREATE TABLE complaints (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complaint_code VARCHAR(20) UNIQUE NOT NULL,
    student_id INT NOT NULL,
    department_id INT NOT NULL,
    title VARCHAR(200) NOT NULL,
    description TEXT NOT NULL,
    category VARCHAR(50) NOT NULL,
    priority ENUM('Low', 'Medium', 'High', 'Critical') DEFAULT 'Medium',
    status ENUM('Pending', 'In Progress', 'Resolved') DEFAULT 'Pending',
    sentiment ENUM('Neutral', 'Frustrated', 'Urgent') DEFAULT 'Neutral',
    building ENUM('SAC', 'NAC') NOT NULL,
    floor_label VARCHAR(20) NOT NULL,
    room_code VARCHAR(30) NOT NULL,
    photo_url VARCHAR(255) DEFAULT NULL,
    sla_deadline DATETIME NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (student_id) REFERENCES users(id) ON DELETE CASCADE,
    FOREIGN KEY (department_id) REFERENCES departments(id)
);

-- 4. Audit Logs (Composition with Complaint)
CREATE TABLE audit_logs (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complaint_id INT NOT NULL,
    status_label VARCHAR(50) NOT NULL,
    note VARCHAR(255) NOT NULL,
    updated_by VARCHAR(100) NOT NULL,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE
);

-- 5. Comments
CREATE TABLE comments (
    id INT AUTO_INCREMENT PRIMARY KEY,
    complaint_id INT NOT NULL,
    user_id INT NOT NULL,
    body TEXT NOT NULL,
    is_admin_reply BOOLEAN DEFAULT FALSE,
    created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- 6. Votes & Seen Logs
CREATE TABLE votes (
    complaint_id INT NOT NULL,
    user_id INT NOT NULL,
    PRIMARY KEY (complaint_id, user_id),
    FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

CREATE TABLE seen_logs (
    complaint_id INT NOT NULL,
    user_id INT NOT NULL,
    is_admin_seen BOOLEAN DEFAULT FALSE,
    seen_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (complaint_id, user_id),
    FOREIGN KEY (complaint_id) REFERENCES complaints(id) ON DELETE CASCADE,
    FOREIGN KEY (user_id) REFERENCES users(id) ON DELETE CASCADE
);

-- Seed Departments
INSERT INTO departments (name, routed_category, target_sla_hours) VALUES
('IT Infrastructure', 'Wi-Fi', 12),
('Academic Affairs', 'Academics', 48),
('Library Services', 'Library', 24),
('Hostel & Facilities', 'Hostel', 24),
('Transport Office', 'Transportation', 12);

-- Seed Default Accounts (Password for both: "admin" / "student123" - hashed in PHP in production)
INSERT INTO users (user_code, name, email, password_hash, role) VALUES
('admin', 'System Administrator', 'admin@campus.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'admin'),
('2231279642', 'Balram Jaiswal', 'balram@campus.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student'),
('2232512642', 'Poner Hossain Piyal', 'poner@campus.edu', '$2y$10$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi', 'student');