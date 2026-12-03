-- AirAsia Rewards Redemption seed data (HW4)
-- Run after schema.sql. Parent rows are inserted before the rows that reference them.
--
-- Test logins (plain text shown here for grading only; the database stores password_hash() values):
--   Admin     bsmith / mysecret
--   Customer  pjones / acrobat
--   Customers kwong, mtan, rlee / rewards

PRAGMA foreign_keys = ON;

INSERT INTO USER (userId, userName, password, firstName, lastName, role) VALUES
(1, 'bsmith', '$2y$10$Y13LKwA5fRYWDjYwBNO1TucMsM92jO1EV7yvOJISXyY0Vegg0aViO', 'Bob', 'Smith', 'Admin'),
(2, 'pjones', '$2y$10$.dmUfUmCouaNl.1gw5qgXuOQf/ElVXRuRZqOm6Yfs2UWqfUoOiaDy', 'Pat', 'Jones', 'Customer'),
(3, 'kwong', '$2y$10$ZNDo4WtJRn5e7EwfxQ5/m.IpHqGq84kPSOkU./N1EcdDdZmYL8jtu', 'Kai', 'Wong', 'Customer'),
(4, 'mtan', '$2y$10$ZNDo4WtJRn5e7EwfxQ5/m.IpHqGq84kPSOkU./N1EcdDdZmYL8jtu', 'Mei', 'Tan', 'Customer'),
(5, 'rlee', '$2y$10$ZNDo4WtJRn5e7EwfxQ5/m.IpHqGq84kPSOkU./N1EcdDdZmYL8jtu', 'Ravi', 'Lee', 'Customer');

-- Existing HW3 accounts; userId now references USER.
INSERT INTO ACCOUNT (userId, accountType, points) VALUES
(1, 'BIG Gold', 25000),
(2, 'BIG Platinum', 60000),
(3, 'BIG Member', 4500),
(4, 'BIG Gold', 15000),
(5, 'BIG Member', 8200);

-- Existing HW3 gift cards.
INSERT INTO GIFTCARD (cardName, cardType, cardValue, points) VALUES
('AirAsia $100 Flight Voucher', 'Travel', 100.00, 10000),
('Plaza Premium Lounge Pass', 'Travel', 50.00, 5000),
('SANTAN Inflight Meal Combo', 'Dining', 12.00, 1200),
('20kg Extra Baggage Voucher', 'Travel', 25.00, 2500),
('AirAsia $50 Flight Pass', 'Travel', 50.00, 5000),
('Hot Seat Selection Voucher', 'Travel', 18.00, 1800),
('AirAsia $250 International Voucher', 'Travel', 250.00, 24000),
('Kuala Lumpur Airport Express Pass', 'Travel', 15.00, 1500),
('SANTAN Nasi Lemak & Coffee Set', 'Dining', 10.00, 1000),
('T&Co Specialty Cafe $20 Card', 'Dining', 20.00, 2000),
('Penang Street Food Tasting Pass', 'Dining', 35.00, 3500),
('Bangkok Rooftop Dining $75 Credit', 'Dining', 75.00, 7200),
('Inflight Wi-Fi Full Flight Pass', 'Entertainment', 15.00, 1500),
('GSC Cinema 2-Ticket Bundle', 'Entertainment', 22.00, 2200),
('Sunway Lagoon Theme Park Day Pass', 'Entertainment', 60.00, 5800),
('Spotify 3-Month Premium Voucher', 'Entertainment', 30.00, 3000),
('AirAsia Duty-Free $40 Shopping Card', 'Lifestyle', 40.00, 4000),
('Tune Hotel 1-Night Stay Voucher', 'Lifestyle', 85.00, 8200),
('Grab Ride & Delivery $25 Credit', 'Lifestyle', 25.00, 2500),
('Spa & Wellness Airport Lounge $45 Pass', 'Lifestyle', 45.00, 4400);
