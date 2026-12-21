CREATE TABLE users (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  username VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(100) NOT NULL,
  role VARCHAR(12) NOT NULL CHECK (role IN ('customer','advisor','mechanic','parts','manager')),
  phone VARCHAR(30) NULL,
  email VARCHAR(120) NULL,
  channel VARCHAR(10) NOT NULL DEFAULT 'SMS',
  pass_hash VARCHAR(255) NOT NULL,
  active TINYINT NOT NULL DEFAULT 1,
  approval VARCHAR(10) NOT NULL DEFAULT 'approved' CHECK (approval IN ('approved','pending','declined')),
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE vehicles (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  owner_id INT NOT NULL REFERENCES users(id),
  plate VARCHAR(15) NOT NULL UNIQUE,
  make VARCHAR(40) NOT NULL,
  model VARCHAR(60) NOT NULL,
  year INT NOT NULL,
  km INT NOT NULL DEFAULT 0
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE services (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  icon VARCHAR(12) NOT NULL DEFAULT 'wrench',
  price DECIMAL(10,2) NOT NULL,
  bookable TINYINT NOT NULL DEFAULT 1
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE suppliers (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  phone VARCHAR(30) NOT NULL,
  lead_time VARCHAR(40) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE parts (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  code VARCHAR(30) NOT NULL UNIQUE,
  name VARCHAR(120) NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  qty INT NOT NULL DEFAULT 0 CHECK (qty >= 0),
  min_qty INT NOT NULL DEFAULT 0,
  supplier_id INT NULL REFERENCES suppliers(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE bookings (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  customer_id INT NOT NULL REFERENCES users(id),
  vehicle_id INT NOT NULL REFERENCES vehicles(id),
  service_id INT NOT NULL REFERENCES services(id),
  job_no VARCHAR(12) NOT NULL DEFAULT '',
  book_date DATE NOT NULL,
  book_time VARCHAR(5) NOT NULL,
  note VARCHAR(300) NOT NULL DEFAULT '',
  status VARCHAR(10) NOT NULL DEFAULT 'pending' CHECK (status IN ('pending','accepted','proposed','rejected','arrived','cancelled')),
  reason VARCHAR(300) NOT NULL DEFAULT '',
  prop_date DATE NULL,
  prop_time VARCHAR(5) NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE jobs (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job_no VARCHAR(10) NOT NULL UNIQUE,
  vehicle_id INT NOT NULL REFERENCES vehicles(id),
  customer_id INT NOT NULL REFERENCES users(id),
  booking_id INT NULL REFERENCES bookings(id),
  mechanic_id INT NULL REFERENCES users(id),
  status VARCHAR(14) NOT NULL DEFAULT 'received',
  km INT NOT NULL DEFAULT 0,
  problems TEXT NOT NULL,
  est_state VARCHAR(10) NOT NULL DEFAULT 'draft' CHECK (est_state IN ('draft','sent','approved','rejected')),
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE job_status_log (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job_id INT NOT NULL REFERENCES jobs(id),
  status VARCHAR(14) NOT NULL,
  by_user INT NULL REFERENCES users(id),
  at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE estimate_lines (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job_id INT NOT NULL REFERENCES jobs(id),
  kind VARCHAR(5) NOT NULL CHECK (kind IN ('svc','part')),
  ref_id INT NOT NULL,
  description VARCHAR(160) NOT NULL,
  qty INT NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE work_logs (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job_id INT NOT NULL REFERENCES jobs(id),
  user_id INT NOT NULL REFERENCES users(id),
  description VARCHAR(300) NOT NULL,
  hours DECIMAL(5,2) NOT NULL,
  at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE parts_used (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  job_id INT NOT NULL REFERENCES jobs(id),
  part_id INT NOT NULL REFERENCES parts(id),
  qty INT NOT NULL,
  at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE stock_moves (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  part_id INT NOT NULL REFERENCES parts(id),
  qty_change INT NOT NULL,
  reason VARCHAR(120) NOT NULL,
  at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE invoices (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  inv_no VARCHAR(12) NOT NULL UNIQUE,
  job_id INT NOT NULL UNIQUE REFERENCES jobs(id),
  total DECIMAL(10,2) NOT NULL,
  paid_method VARCHAR(20) NULL,
  paid_at DATETIME NULL,
  created_at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE invoice_lines (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  invoice_id INT NOT NULL REFERENCES invoices(id),
  kind VARCHAR(5) NOT NULL,
  description VARCHAR(160) NOT NULL,
  qty INT NOT NULL,
  unit_price DECIMAL(10,2) NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE notifications (
  id INT NOT NULL AUTO_INCREMENT PRIMARY KEY,
  user_id INT NULL REFERENCES users(id),
  audience VARCHAR(10) NOT NULL DEFAULT 'customer',
  channel VARCHAR(10) NOT NULL,
  job_no VARCHAR(10) NOT NULL DEFAULT '',
  message VARCHAR(300) NOT NULL,
  at DATETIME NOT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE INDEX ix_jobs_status ON jobs (status);
CREATE INDEX ix_jobs_customer ON jobs (customer_id);
CREATE INDEX ix_jobs_mechanic ON jobs (mechanic_id);
CREATE INDEX ix_bookings_slot ON bookings (book_date, book_time);
CREATE INDEX ix_log_job ON job_status_log (job_id);
CREATE INDEX ix_notes_user ON notifications (user_id);
