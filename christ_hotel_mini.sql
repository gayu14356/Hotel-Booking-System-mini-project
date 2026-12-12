CREATE DATABASE IF NOT EXISTS christ_hotel_mini CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE christ_hotel_mini;
CREATE TABLE IF NOT EXISTS users (
 id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL, phone VARCHAR(10) NOT NULL UNIQUE,
 email VARCHAR(150) NOT NULL UNIQUE, address TEXT NOT NULL, password VARCHAR(255) NOT NULL,
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
);
CREATE TABLE IF NOT EXISTS rooms (
 id INT AUTO_INCREMENT PRIMARY KEY, name VARCHAR(100) NOT NULL UNIQUE, price DECIMAL(10,2) NOT NULL,
 quantity INT NOT NULL DEFAULT 1, adults INT NOT NULL DEFAULT 2, children INT NOT NULL DEFAULT 2,
 image VARCHAR(80) NOT NULL, description VARCHAR(255) NOT NULL, active TINYINT(1) NOT NULL DEFAULT 1
);
CREATE TABLE IF NOT EXISTS bookings (
 id INT AUTO_INCREMENT PRIMARY KEY, user_id INT NOT NULL, room_id INT NOT NULL,
 checkin DATE NOT NULL, checkout DATE NOT NULL, adults INT NOT NULL,
 children_under5 INT NOT NULL DEFAULT 0, children_over5 INT NOT NULL DEFAULT 0,
 nights INT NOT NULL, total DECIMAL(10,2) NOT NULL, advance_paid DECIMAL(10,2) NOT NULL DEFAULT 0,
 status ENUM('pending','confirmed','cancelled') NOT NULL DEFAULT 'pending',
 created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
 FOREIGN KEY(user_id) REFERENCES users(id), FOREIGN KEY(room_id) REFERENCES rooms(id),
 INDEX room_dates(room_id,checkin,checkout,status)
);
INSERT INTO rooms(name,price,quantity,adults,children,image,description) VALUES
('Deluxe Room',1800,3,2,2,'deluxe.jpg','A relaxing room with modern essentials and a comfortable double bed.'),
('Family Suite',3200,2,4,4,'family.jpg','A spacious suite for families, with room for everyone.'),
('Classic Room',1400,4,2,2,'suite.jpg','A simple, elegant room for a peaceful city stay.')
ON DUPLICATE KEY UPDATE price=VALUES(price),quantity=VALUES(quantity),adults=VALUES(adults),children=VALUES(children),image=VALUES(image),description=VALUES(description);
