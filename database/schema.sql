CREATE DATABASE IF NOT EXISTS myfklab CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE myfklab;
SET default_storage_engine=InnoDB;
CREATE TABLE users (
 user_id INT PRIMARY KEY AUTO_INCREMENT, full_name VARCHAR(120) NOT NULL, email VARCHAR(190) NOT NULL UNIQUE, password_hash VARCHAR(255) NOT NULL,
 student_number VARCHAR(40) UNIQUE, role ENUM('Student','Staff','Administrator') NOT NULL DEFAULT 'Student', academic_program VARCHAR(120), phone VARCHAR(40),
 account_status ENUM('Pending','Approved','Rejected','Disabled') NOT NULL DEFAULT 'Pending', verified_by_id INT, FOREIGN KEY(verified_by_id) REFERENCES users(user_id)
);
CREATE TABLE student_verifications (
 verification_id INT PRIMARY KEY AUTO_INCREMENT, student_id INT NOT NULL, student_document VARCHAR(80) NOT NULL, enrollment_document VARCHAR(80) NOT NULL,
 verification_status ENUM('Pending','Approved','Rejected') NOT NULL DEFAULT 'Pending', submitted_at DATETIME DEFAULT CURRENT_TIMESTAMP,
 reviewed_at DATETIME, reviewed_by_id INT, feedback VARCHAR(255), FOREIGN KEY(student_id) REFERENCES users(user_id), FOREIGN KEY(reviewed_by_id) REFERENCES users(user_id)
);
CREATE TABLE labs (
 lab_id INT PRIMARY KEY AUTO_INCREMENT, lab_name VARCHAR(120) NOT NULL, lab_code VARCHAR(40) NOT NULL UNIQUE, location VARCHAR(120) NOT NULL,
 capacity INT NOT NULL CHECK(capacity>0), description VARCHAR(255), lab_status ENUM('Open','Closed','Inactive') DEFAULT 'Open' NOT NULL, closure_reason VARCHAR(255), closure_start DATE, closure_end DATE
);
CREATE TABLE spaces (
 space_id INT PRIMARY KEY AUTO_INCREMENT, space_code VARCHAR(40) NOT NULL, space_type ENUM('Room','Workstation') NOT NULL, capacity INT NOT NULL CHECK(capacity>0),
 opens_at TIME, closes_at TIME, CHECK(closes_at>opens_at),
 space_status ENUM('Open','Closed','Inactive') DEFAULT 'Open' NOT NULL, closure_reason VARCHAR(255), closure_start DATE, closure_end DATE, lab_id INT NOT NULL, UNIQUE(lab_id,space_code), FOREIGN KEY(lab_id) REFERENCES labs(lab_id)
);
CREATE TABLE equipment (
 equipment_id INT PRIMARY KEY AUTO_INCREMENT, asset_code VARCHAR(40) NOT NULL UNIQUE, equipment_name VARCHAR(120) NOT NULL, category VARCHAR(80) NOT NULL,
 owner_name VARCHAR(120) NOT NULL, description VARCHAR(255), equipment_condition ENUM('Good','Minor Damage','Severe Damage','Missing') NOT NULL DEFAULT 'Good',
 availability_status ENUM('Pending','Available','Reserved','Borrowed','Maintenance','Inactive') NOT NULL DEFAULT 'Pending', lab_id INT NOT NULL, approved_by_id INT,
 qr_token CHAR(48) NOT NULL UNIQUE, FOREIGN KEY(lab_id) REFERENCES labs(lab_id), FOREIGN KEY(approved_by_id) REFERENCES users(user_id)
);
CREATE TABLE lab_reservations (
 reservation_id INT PRIMARY KEY AUTO_INCREMENT, booking_date DATE NOT NULL, start_time TIME NOT NULL, end_time TIME NOT NULL, CHECK(end_time>start_time),
 booking_status ENUM('Pending','Confirmed','Completed','Cancelled') NOT NULL DEFAULT 'Confirmed', booking_qr_code CHAR(48) NOT NULL UNIQUE, booking_purpose VARCHAR(255) NOT NULL,
 user_id INT NOT NULL, space_id INT NOT NULL, checked_in_at DATETIME, checked_in_by INT, INDEX(space_id,booking_date,booking_status),
 FOREIGN KEY(user_id) REFERENCES users(user_id), FOREIGN KEY(space_id) REFERENCES spaces(space_id), FOREIGN KEY(checked_in_by) REFERENCES users(user_id)
);
CREATE TABLE borrowing (
 borrowing_id INT PRIMARY KEY AUTO_INCREMENT, request_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP, requested_pickup DATE NOT NULL, pickup_date DATETIME, expected_return_date DATE NOT NULL,
 actual_return_date DATETIME, borrowing_status ENUM('Pending','Approved','Rejected','Borrowed','Returned','Cancelled') NOT NULL DEFAULT 'Pending',
 return_condition ENUM('Good','Minor Damage','Severe Damage','Missing'), inspection_remarks VARCHAR(255), borrowing_purpose VARCHAR(255) NOT NULL,
 borrowing_qr_token CHAR(48) NOT NULL UNIQUE, student_id INT NOT NULL, equipment_id INT NOT NULL, inspected_by_id INT, INDEX(equipment_id,borrowing_status),
 FOREIGN KEY(student_id) REFERENCES users(user_id), FOREIGN KEY(equipment_id) REFERENCES equipment(equipment_id), FOREIGN KEY(inspected_by_id) REFERENCES users(user_id)
);
CREATE TABLE violations (
 violation_id INT PRIMARY KEY AUTO_INCREMENT, violation_type ENUM('Late return','Policy breach','Damage or loss') NOT NULL, violation_date DATE NOT NULL,
 violation_status ENUM('Open','Issued','Cancelled') NOT NULL DEFAULT 'Open', violation_description VARCHAR(255) NOT NULL, student_id INT NOT NULL, borrowing_id INT, recorded_by_id INT,
 UNIQUE(borrowing_id,violation_type), FOREIGN KEY(student_id) REFERENCES users(user_id), FOREIGN KEY(borrowing_id) REFERENCES borrowing(borrowing_id), FOREIGN KEY(recorded_by_id) REFERENCES users(user_id)
);
CREATE TABLE penalties (
 penalty_id INT PRIMARY KEY AUTO_INCREMENT, fine_amount DECIMAL(10,2) NOT NULL CHECK(fine_amount>=0), demerit_points INT NOT NULL CHECK(demerit_points IN(10,15,20)),
 issue_date DATE NOT NULL, payment_due_date DATE NOT NULL, payment_status ENUM('Unpaid','Partial','Paid','No fine','Cancelled') NOT NULL, amount_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
 CHECK(amount_paid>=0 AND amount_paid<=fine_amount), violation_id INT NOT NULL UNIQUE, issued_by_id INT NOT NULL, receipt_token CHAR(48) NOT NULL UNIQUE,
 FOREIGN KEY(violation_id) REFERENCES violations(violation_id), FOREIGN KEY(issued_by_id) REFERENCES users(user_id)
);
CREATE TABLE privilege_restrictions (
 restriction_id INT PRIMARY KEY AUTO_INCREMENT, restriction_type ENUM('Booking','Borrowing','Both') NOT NULL, start_date DATE NOT NULL, end_date DATE NOT NULL, CHECK(end_date>=start_date),
 restriction_status ENUM('Active','Expired','Cancelled') NOT NULL DEFAULT 'Active', reason VARCHAR(255) NOT NULL, student_id INT NOT NULL, source_penalty_id INT,
 FOREIGN KEY(student_id) REFERENCES users(user_id), FOREIGN KEY(source_penalty_id) REFERENCES penalties(penalty_id)
);
CREATE TABLE payment_records (
 payment_id INT PRIMARY KEY AUTO_INCREMENT, penalty_id INT NOT NULL, amount DECIMAL(10,2) NOT NULL CHECK(amount>0), recorded_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 recorded_by INT NOT NULL, reference VARCHAR(80) NOT NULL UNIQUE, FOREIGN KEY(penalty_id) REFERENCES penalties(penalty_id), FOREIGN KEY(recorded_by) REFERENCES users(user_id)
);
