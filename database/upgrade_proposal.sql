ALTER TABLE labs
    ADD COLUMN IF NOT EXISTS description VARCHAR(255),
    ADD COLUMN IF NOT EXISTS closure_start DATE,
    ADD COLUMN IF NOT EXISTS closure_end DATE;
ALTER TABLE spaces
    ADD COLUMN IF NOT EXISTS opens_at TIME,
    ADD COLUMN IF NOT EXISTS closes_at TIME,
    ADD COLUMN IF NOT EXISTS closure_start DATE,
    ADD COLUMN IF NOT EXISTS closure_end DATE;
ALTER TABLE borrowing
    MODIFY borrowing_status ENUM('Pending','Approved','Rejected','Borrowed','Returned','Cancelled') NOT NULL DEFAULT 'Pending';
