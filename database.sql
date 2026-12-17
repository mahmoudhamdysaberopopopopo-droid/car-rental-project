CREATE DATABASE IF NOT EXISTS car_rental_db CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE car_rental_db;

CREATE TABLE IF NOT EXISTS branches (
  branch_id INT AUTO_INCREMENT PRIMARY KEY,
  branch_name VARCHAR(100) NOT NULL,
  city VARCHAR(100) NOT NULL,
  address VARCHAR(255) NOT NULL,
  phone VARCHAR(30),
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY uq_branch_location (branch_name, city)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS users (
  user_id INT AUTO_INCREMENT PRIMARY KEY,
  full_name VARCHAR(120) NOT NULL,
  email VARCHAR(190) NOT NULL UNIQUE,
  phone VARCHAR(30) NOT NULL,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('admin','customer') NOT NULL DEFAULT 'customer',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS cars (
  car_id INT AUTO_INCREMENT PRIMARY KEY,
  branch_id INT NOT NULL,
  brand VARCHAR(70) NOT NULL,
  model VARCHAR(90) NOT NULL,
  model_year SMALLINT UNSIGNED NOT NULL,
  plate_id VARCHAR(30) NOT NULL UNIQUE,
  color VARCHAR(40) NOT NULL,
  transmission ENUM('automatic','manual') NOT NULL DEFAULT 'automatic',
  seats TINYINT UNSIGNED NOT NULL DEFAULT 5,
  daily_price DECIMAL(10,2) NOT NULL,
  status ENUM('active','out_of_service','inactive') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  CONSTRAINT fk_cars_branch FOREIGN KEY (branch_id) REFERENCES branches(branch_id),
  CONSTRAINT chk_car_price CHECK (daily_price > 0),
  INDEX ix_cars_search (status, brand, model, model_year, daily_price)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS car_status_history (
  history_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  car_id INT NOT NULL,
  status ENUM('active','out_of_service','inactive') NOT NULL,
  from_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  to_date DATETIME NULL,
  changed_by INT NULL,
  note VARCHAR(255),
  CONSTRAINT fk_status_car FOREIGN KEY (car_id) REFERENCES cars(car_id),
  CONSTRAINT fk_status_user FOREIGN KEY (changed_by) REFERENCES users(user_id) ON DELETE SET NULL,
  INDEX ix_status_day (car_id, from_date, to_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS reservations (
  reservation_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  car_id INT NOT NULL,
  pickup_branch INT NOT NULL,
  return_branch INT NOT NULL,
  start_date DATE NOT NULL,
  end_date DATE NOT NULL,
  daily_rate DECIMAL(10,2) NOT NULL,
  total_amount DECIMAL(12,2) NOT NULL,
  status ENUM('confirmed','active','completed','cancelled') NOT NULL DEFAULT 'confirmed',
  created_at TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP,
  picked_up_at DATETIME NULL,
  returned_at DATETIME NULL,
  CONSTRAINT fk_res_user FOREIGN KEY (user_id) REFERENCES users(user_id),
  CONSTRAINT fk_res_car FOREIGN KEY (car_id) REFERENCES cars(car_id),
  CONSTRAINT fk_res_pickup FOREIGN KEY (pickup_branch) REFERENCES branches(branch_id),
  CONSTRAINT fk_res_return FOREIGN KEY (return_branch) REFERENCES branches(branch_id),
  CONSTRAINT chk_res_dates CHECK (end_date > start_date),
  CONSTRAINT chk_res_daily_rate CHECK (daily_rate > 0),
  CONSTRAINT chk_res_total_amount CHECK (total_amount > 0),
  INDEX ix_res_car_dates (car_id, status, start_date, end_date),
  INDEX ix_res_customer (user_id, start_date)
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS payments (
  payment_id BIGINT AUTO_INCREMENT PRIMARY KEY,
  reservation_id BIGINT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  payment_method ENUM('cash','card','bank_transfer') NOT NULL,
  payment_status ENUM('paid','refunded') NOT NULL DEFAULT 'paid',
  payment_date DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
  received_by INT NULL,
  reference_no VARCHAR(80) NULL,
  CONSTRAINT fk_payment_reservation FOREIGN KEY (reservation_id) REFERENCES reservations(reservation_id),
  CONSTRAINT fk_payment_user FOREIGN KEY (received_by) REFERENCES users(user_id) ON DELETE SET NULL,
  CONSTRAINT chk_payment_amount CHECK (amount > 0),
  INDEX ix_payment_date (payment_date, payment_status)
) ENGINE=InnoDB;
