CREATE DATABASE IF NOT EXISTS skillsbridge CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE skillsbridge;

CREATE TABLE users(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(100) NOT NULL,
  email VARCHAR(150) NOT NULL UNIQUE,
  password_hash VARCHAR(255) NOT NULL,
  role ENUM('client','freelancer','both','admin') NOT NULL DEFAULT 'both',
  active_mode ENUM('client','freelancer') NOT NULL DEFAULT 'freelancer',
  status ENUM('active','blocked') NOT NULL DEFAULT 'active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

CREATE TABLE profiles(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  bio TEXT,
  photo VARCHAR(255),
  city VARCHAR(100),
  country VARCHAR(100),
  education VARCHAR(180),
  experience_level ENUM('Beginner','Intermediate','Expert') NOT NULL DEFAULT 'Beginner',
  github_url VARCHAR(255),
  portfolio_url VARCHAR(255),
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE skills(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE user_skills(
  user_id INT NOT NULL,
  skill_id INT NOT NULL,
  PRIMARY KEY(user_id,skill_id),
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY(skill_id) REFERENCES skills(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE categories(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(80) NOT NULL UNIQUE
) ENGINE=InnoDB;

CREATE TABLE services(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  category_id INT NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT NOT NULL,
  price DECIMAL(10,2) NOT NULL,
  delivery_days INT NOT NULL,
  status ENUM('Active','Inactive') DEFAULT 'Active',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE,
  FOREIGN KEY(category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE projects(
  id INT AUTO_INCREMENT PRIMARY KEY,
  client_id INT NOT NULL,
  freelancer_id INT NULL,
  category_id INT NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT NOT NULL,
  attachment VARCHAR(255) NULL,
  budget DECIMAL(10,2) NOT NULL,
  contract_amount DECIMAL(10,2) NULL,
  deadline DATE NULL,
  level ENUM('Beginner','Intermediate','Expert') DEFAULT 'Beginner',
  status ENUM('Open','In Progress','Submitted','Completed','Cancelled','Closed') DEFAULT 'Open',
  approval_status ENUM('Pending','Approved','Rejected') DEFAULT 'Approved',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  INDEX(status),
  INDEX(category_id),
  FOREIGN KEY(client_id) REFERENCES users(id),
  FOREIGN KEY(freelancer_id) REFERENCES users(id) ON DELETE SET NULL,
  FOREIGN KEY(category_id) REFERENCES categories(id)
) ENGINE=InnoDB;

CREATE TABLE project_skills(
  project_id INT NOT NULL,
  skill_id INT NOT NULL,
  PRIMARY KEY(project_id,skill_id),
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY(skill_id) REFERENCES skills(id)
) ENGINE=InnoDB;

CREATE TABLE applications(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  applicant_user_id INT NOT NULL,
  cover_message TEXT,
  expected_price DECIMAL(10,2),
  portfolio_link VARCHAR(255),
  status ENUM('Pending','Shortlisted','Accepted','Rejected','Withdrawn') DEFAULT 'Pending',
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY one_application_per_project(project_id,applicant_user_id),
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY(applicant_user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE portfolio_items(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  title VARCHAR(180) NOT NULL,
  description TEXT,
  image VARCHAR(255),
  link VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE teams(
  id INT AUTO_INCREMENT PRIMARY KEY,
  name VARCHAR(120) NOT NULL,
  description TEXT,
  lead_user_id INT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(lead_user_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE team_members(
  team_id INT NOT NULL,
  user_id INT NOT NULL,
  role VARCHAR(60) DEFAULT 'Member',
  status ENUM('invited','accepted','declined') DEFAULT 'invited',
  PRIMARY KEY(team_id,user_id),
  FOREIGN KEY(team_id) REFERENCES teams(id) ON DELETE CASCADE,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE tasks(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  title VARCHAR(180) NOT NULL,
  status ENUM('To Do','In Progress','Done') DEFAULT 'To Do',
  due_date DATE NULL,
  assigned_to INT NULL,
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY(assigned_to) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE messages(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  sender_id INT NOT NULL,
  receiver_id INT NOT NULL,
  body TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY(sender_id) REFERENCES users(id),
  FOREIGN KEY(receiver_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE reviews(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  reviewer_id INT NOT NULL,
  reviewed_id INT NOT NULL,
  rating TINYINT NOT NULL,
  comment TEXT,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  UNIQUE KEY one_review_per_user(project_id,reviewer_id),
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY(reviewer_id) REFERENCES users(id),
  FOREIGN KEY(reviewed_id) REFERENCES users(id)
) ENGINE=InnoDB;

CREATE TABLE notifications(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  type VARCHAR(60),
  message TEXT NOT NULL,
  is_read TINYINT(1) DEFAULT 0,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

-- ====== NAYI TABLES (Payment + Dispute + Chatbot) ======

CREATE TABLE wallets(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  balance DECIMAL(12,2) DEFAULT 0.00,
  escrow_balance DECIMAL(12,2) DEFAULT 0.00,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE milestones(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  title VARCHAR(180) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  status ENUM('pending','funded','submitted','approved','released','disputed','refunded','split') DEFAULT 'pending',
  due_date DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE transactions(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL,
  project_id INT NULL,
  milestone_id INT NULL,
  type ENUM('deposit','escrow_fund','escrow_release','refund','withdraw','fee') NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  balance_after DECIMAL(12,2) NOT NULL DEFAULT 0,
  note VARCHAR(255),
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id),
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE SET NULL,
  FOREIGN KEY(milestone_id) REFERENCES milestones(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE platform_ledger(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  milestone_id INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  note VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY(milestone_id) REFERENCES milestones(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE disputes(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  milestone_id INT NULL,
  opened_by INT NOT NULL,
  reason TEXT NOT NULL,
  evidence TEXT,
  status ENUM('open','resolved_release','resolved_refund','resolved_split','closed') DEFAULT 'open',
  admin_decision TEXT,
  resolved_by INT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  resolved_at TIMESTAMP NULL,
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY(milestone_id) REFERENCES milestones(id) ON DELETE SET NULL,
  FOREIGN KEY(opened_by) REFERENCES users(id),
  FOREIGN KEY(resolved_by) REFERENCES users(id) ON DELETE SET NULL
) ENGINE=InnoDB;

CREATE TABLE faq(
  id INT AUTO_INCREMENT PRIMARY KEY,
  keywords VARCHAR(255) NOT NULL,
  answer TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

INSERT INTO categories(name) VALUES
('Web Development'),('Graphic Design'),('Content Writing'),('Video Editing'),('Data Entry');

INSERT INTO faq (keywords, answer) VALUES
('payment,adai,gari,pesa,wallet,escrow', 'Demo mein client pehle 50% apne wallet se escrow mein fund karta hai. Kaam approve hone par freelancer ko 90% internal wallet credit milta hai; 10% platform fee ledger mein record hoti hai. Yeh demo hai: real card/bank payments aur withdrawals abhi connected nahin.'),
('dispute,tanaza,jhagra,masla,shikayat', 'Dashboard se funded milestone ke liye dispute kholo. Dispute resolve hone tak escrow freeze rahega. Admin release, refund ya 50/50 split ka faisla kar sakta hai.'),
('milestone,stage,marhala,hissa,payment', 'Freelancer hire hone par budget ke 2 milestones bante hain. Client pehle 50% escrow mein fund karta hai. Kaam submit aur approve hone par pehla hissa release hota hai; phir baqi 50% fund ho kar final work complete hota hai.'),
('withdraw,nikalna,bank,account', 'Filhal wallet demo hai; bank transfer ya withdrawal supported nahin. Real payment provider integrate hone se pehle demo balances ko real paisa na samjhein.'),
('register,account,bana,signup', 'Register page par jao, name, email, password do, role select karo. Ek account client aur freelancer dono kaam kar sakta hai.'),
('apply,application,kaam,project,message,client', 'Freelancer project par apply karta hai. Client ko dashboard notification aur application milti hai. Accept hone par freelancer ko notification milti hai; client pehle 50% escrow fund karta hai, tab freelancer kaam submit kar sakta hai.'),
('review,rating,stars,feedback', 'Project complete hone ke baad dono parties ek dusre ko review de sakti hain. Dashboard mein "Give Review" button aayega.');