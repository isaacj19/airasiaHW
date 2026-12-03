-- AirAsia Rewards Redemption schema (HW4)
-- Table and column names follow the AirAsia Requirements Document data structures and ERD:
--   USER 1 --< ACCOUNT 1 --< REDEMPTION >-- 1 GIFTCARD

PRAGMA foreign_keys = ON;

-- Drop child tables before the parent tables they reference.
DROP TABLE IF EXISTS REDEMPTION;
DROP TABLE IF EXISTS ACCOUNT;
DROP TABLE IF EXISTS GIFTCARD;
DROP TABLE IF EXISTS USER;

-- USER: one login per person. password stores a password_hash() value, never plain text.
CREATE TABLE USER (
    userId INTEGER PRIMARY KEY AUTOINCREMENT,
    userName VARCHAR(100) NOT NULL UNIQUE COLLATE NOCASE,  -- 'PJones' and 'pjones' count as the same username
    password VARCHAR(100) NOT NULL,
    firstName VARCHAR(100) NOT NULL,
    lastName VARCHAR(100) NOT NULL,
    role VARCHAR(100) NOT NULL CHECK (role IN ('Admin', 'Customer'))
);

-- ACCOUNT: rewards account and points balance. One USER can have many ACCOUNTs.
CREATE TABLE ACCOUNT (
    accountId INTEGER PRIMARY KEY AUTOINCREMENT,
    userId INTEGER NOT NULL,
    accountType VARCHAR(100) NOT NULL,
    points INTEGER NOT NULL CHECK (points >= 0),
    FOREIGN KEY (userId) REFERENCES USER (userId)
);

-- GIFTCARD: catalog of cards that can be redeemed (unchanged from HW3).
CREATE TABLE GIFTCARD (
    cardId INTEGER PRIMARY KEY AUTOINCREMENT,
    cardName VARCHAR(100) NOT NULL,
    cardType VARCHAR(100) NOT NULL,
    cardValue REAL NOT NULL CHECK (cardValue > 0),
    points INTEGER NOT NULL CHECK (points > 0)
);

-- REDEMPTION: one row per gift card redeemed from an ACCOUNT.
-- date is stored as text in 'YYYY-MM-DD HH:MM:SS' format.
CREATE TABLE REDEMPTION (
    redeemId INTEGER PRIMARY KEY AUTOINCREMENT,
    date VARCHAR(100) NOT NULL,
    accountId INTEGER NOT NULL,
    cardId INTEGER NOT NULL,
    pointsRedeemed INTEGER NOT NULL CHECK (pointsRedeemed > 0),
    FOREIGN KEY (accountId) REFERENCES ACCOUNT (accountId),
    FOREIGN KEY (cardId) REFERENCES GIFTCARD (cardId)
);
