CREATE TABLE users (usr_id INT, usr_full_name VARCHAR(100));
CREATE TABLE articles (
    article_id INT, title VARCHAR(100), description VARCHAR(100), body TEXT, thumbnail VARCHAR(100),
    date TIMESTAMP, article_type VARCHAR(20), status VARCHAR(20), user_id INT
);
CREATE TABLE dvt_projects (
    proj_id INT, proj_title VARCHAR(100), proj_subtitle VARCHAR(100), project_essay TEXT,
    proj_thumbnail VARCHAR(100), date_started DATETIME, status VARCHAR(20)
);
CREATE TABLE boards (id INT, fname VARCHAR(42), lname VARCHAR(42), position VARCHAR(48), status VARCHAR(12));
CREATE TABLE employee_positions (pos_id INT, pos_title VARCHAR(50), emp_max_number INT);
CREATE TABLE employees (
    emp_id INT, emp_first_name VARCHAR(50), emp_sec_name VARCHAR(50), emp_bio VARCHAR(100),
    emp_pic VARCHAR(100), emp_status VARCHAR(10), emp_pos_id VARCHAR(4)
);
CREATE TABLE employee_phone (id INT, phone_number VARCHAR(30), emp_id INT);
CREATE TABLE emp_email_addr (id INT, email_addr VARCHAR(90), emp_id INT);
CREATE TABLE messages (
    msg_id INT, sender_name VARCHAR(70), sender_email VARCHAR(100), subject VARCHAR(150),
    message TEXT, sender_country VARCHAR(50), date_sent TIMESTAMP
);

INSERT INTO users VALUES (91, 'Example Author');
INSERT INTO articles VALUES (92, 'Original article', 'Example description', '<p>Example body.</p>', 'thumbnail.jpg', '2024-01-01 12:00:00', 'news', 'published', 91);
INSERT INTO dvt_projects VALUES (93, 'Garden Project', 'Example subtitle', '<p>Example project.</p>', 'project.jpg', '2024-01-02 12:00:00', 'done');
INSERT INTO boards VALUES (94, 'Example', 'Member', 'Chair', 'active');
INSERT INTO employee_positions VALUES (95, 'Coordinator', 1);
INSERT INTO employees VALUES (96, 'Example', 'Staff', 'Example bio', 'photo.jpg', 'active', '95');
INSERT INTO employee_phone VALUES (97, '000000000', 96);
INSERT INTO emp_email_addr VALUES (98, 'staff@example.test', 96);
INSERT INTO messages VALUES (99, 'Example Sender', 'sender@example.test', 'Example subject', 'Example message', 'Rwanda', '2024-01-03 12:00:00');

REVOKE ALL PRIVILEGES, GRANT OPTION FROM 'legacy_reader'@'%';
GRANT SELECT ON trip_legacy.* TO 'legacy_reader'@'%';
