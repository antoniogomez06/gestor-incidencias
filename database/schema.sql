-- Las fechas con hora se guardan en UTC. La aplicación las pasa a hora española al enseñarlas.

CREATE TABLE customers (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(140) NOT NULL,
  tax_id VARCHAR(20) NULL,
  city VARCHAR(80) NULL,
  email VARCHAR(140) NULL,
  phone VARCHAR(30) NULL,
  erp_id VARCHAR(140) NULL UNIQUE COMMENT 'Identificador en ERPNext, para no duplicar al importar'
);

CREATE TABLE users (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(140) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('manager', 'technician', 'customer') NOT NULL,
  customer_id INT UNSIGNED NULL,
  active BOOLEAN NOT NULL DEFAULT TRUE,
  FOREIGN KEY (customer_id) REFERENCES customers (id),
  CONSTRAINT customer_user_has_company CHECK ((role = 'customer') = (customer_id IS NOT NULL))
);

CREATE TABLE login_attempts (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  email VARCHAR(140) NOT NULL,
  ip VARCHAR(45) NOT NULL,
  attempted_at DATETIME NOT NULL,
  KEY (email, attempted_at),
  KEY (ip, attempted_at)
);

CREATE TABLE equipment (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  kind ENUM('desktop', 'laptop', 'server', 'printer', 'network', 'other') NOT NULL,
  brand VARCHAR(60) NOT NULL,
  model VARCHAR(80) NOT NULL,
  serial VARCHAR(80) NOT NULL,
  status ENUM('in_use', 'stock', 'repair', 'retired') NOT NULL DEFAULT 'stock',
  hostname VARCHAR(80) NULL,
  os VARCHAR(100) NULL,
  cpu VARCHAR(100) NULL,
  ram_gb SMALLINT UNSIGNED NULL,
  disk_gb INT UNSIGNED NULL,
  purchased_on DATE NULL,
  warranty_until DATE NULL,
  seen_at DATETIME NULL COMMENT 'Última vez que el script de inventario informó de este equipo',
  UNIQUE KEY (customer_id, serial),
  KEY (warranty_until),
  FOREIGN KEY (customer_id) REFERENCES customers (id)
);

-- Quién ha tenido cada equipo. Nunca se borra: se cierra poniendo la fecha de fin.
CREATE TABLE assignments (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  equipment_id INT UNSIGNED NOT NULL,
  person VARCHAR(100) NOT NULL,
  starts_on DATE NOT NULL,
  ends_on DATE NULL,
  -- MySQL no tiene índices parciales. Esta columna vale el id del equipo solo mientras la entrega
  -- está abierta, y como un índice único admite varios NULL, impide que haya dos abiertas a la vez.
  open_for INT UNSIGNED AS (IF(ends_on IS NULL, equipment_id, NULL)) STORED,
  UNIQUE KEY one_open_assignment (open_for),
  KEY (equipment_id, starts_on),
  FOREIGN KEY (equipment_id) REFERENCES equipment (id),
  CONSTRAINT dates_in_order CHECK (ends_on IS NULL OR ends_on >= starts_on)
);

CREATE TABLE tickets (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  equipment_id INT UNSIGNED NULL,
  title VARCHAR(140) NOT NULL,
  description TEXT NOT NULL,
  priority ENUM('low', 'normal', 'high', 'urgent') NOT NULL DEFAULT 'normal',
  status ENUM('new', 'in_progress', 'waiting', 'resolved', 'closed') NOT NULL DEFAULT 'new',
  assigned_to INT UNSIGNED NULL,
  created_by INT UNSIGNED NOT NULL,
  created_at DATETIME NOT NULL,
  due_at DATETIME NOT NULL,
  waiting_since DATETIME NULL COMMENT 'Mientras se espera al cliente, el plazo no corre',
  resolved_at DATETIME NULL,
  KEY (status, due_at),
  KEY (customer_id, created_at),
  KEY (assigned_to, status),
  KEY (equipment_id, created_at),
  KEY (resolved_at),
  FULLTEXT KEY (title, description),
  FOREIGN KEY (customer_id) REFERENCES customers (id),
  FOREIGN KEY (equipment_id) REFERENCES equipment (id),
  FOREIGN KEY (assigned_to) REFERENCES users (id),
  FOREIGN KEY (created_by) REFERENCES users (id)
);

-- Todo lo que pasa en una incidencia: comentarios y cambios.
CREATE TABLE ticket_events (
  id BIGINT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  ticket_id INT UNSIGNED NOT NULL,
  user_id INT UNSIGNED NOT NULL,
  kind ENUM('comment', 'note', 'status', 'assigned', 'priority') NOT NULL COMMENT 'note: solo la ven los técnicos',
  body TEXT NOT NULL,
  created_at DATETIME NOT NULL,
  KEY (ticket_id, id),
  FOREIGN KEY (ticket_id) REFERENCES tickets (id) ON DELETE CASCADE,
  FOREIGN KEY (user_id) REFERENCES users (id)
);

CREATE TABLE holidays (
  day DATE PRIMARY KEY,
  name VARCHAR(80) NOT NULL
);

-- Claves para el script de inventario. Se guarda solo la huella: si roban la tabla, no sirven.
CREATE TABLE api_tokens (
  id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
  customer_id INT UNSIGNED NOT NULL,
  token_hash CHAR(64) NOT NULL UNIQUE,
  created_at DATETIME NOT NULL,
  used_at DATETIME NULL,
  FOREIGN KEY (customer_id) REFERENCES customers (id)
);
