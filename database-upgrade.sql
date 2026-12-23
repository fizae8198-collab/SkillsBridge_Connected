USE skillsbridge;

CREATE TABLE IF NOT EXISTS wallets(
  id INT AUTO_INCREMENT PRIMARY KEY,
  user_id INT NOT NULL UNIQUE,
  balance DECIMAL(12,2) DEFAULT 0.00,
  escrow_balance DECIMAL(12,2) DEFAULT 0.00,
  updated_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
  FOREIGN KEY(user_id) REFERENCES users(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS milestones(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  title VARCHAR(180) NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  status ENUM('pending','funded','submitted','approved','released','disputed','refunded','split') DEFAULT 'pending',
  due_date DATE NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE
) ENGINE=InnoDB;

ALTER TABLE milestones
  MODIFY status ENUM('pending','funded','submitted','approved','released','disputed','refunded','split')
  DEFAULT 'pending';

ALTER TABLE projects
  ADD COLUMN contract_amount DECIMAL(10,2) NULL AFTER budget;

CREATE TABLE IF NOT EXISTS transactions(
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

CREATE TABLE IF NOT EXISTS platform_ledger(
  id INT AUTO_INCREMENT PRIMARY KEY,
  project_id INT NOT NULL,
  milestone_id INT NOT NULL,
  amount DECIMAL(12,2) NOT NULL,
  note VARCHAR(255) NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP,
  FOREIGN KEY(project_id) REFERENCES projects(id) ON DELETE CASCADE,
  FOREIGN KEY(milestone_id) REFERENCES milestones(id) ON DELETE CASCADE
) ENGINE=InnoDB;

CREATE TABLE IF NOT EXISTS disputes(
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

CREATE TABLE IF NOT EXISTS faq(
  id INT AUTO_INCREMENT PRIMARY KEY,
  keywords VARCHAR(255) NOT NULL,
  answer TEXT NOT NULL,
  created_at TIMESTAMP DEFAULT CURRENT_TIMESTAMP
) ENGINE=InnoDB;

UPDATE projects p
SET p.contract_amount = CASE
  WHEN (SELECT a.expected_price FROM applications a
        WHERE a.project_id=p.id AND a.applicant_user_id=p.freelancer_id AND a.status='Accepted'
        LIMIT 1) BETWEEN 2 AND p.budget
    THEN (SELECT a.expected_price FROM applications a
          WHERE a.project_id=p.id AND a.applicant_user_id=p.freelancer_id AND a.status='Accepted'
          LIMIT 1)
  ELSE p.budget
END
WHERE p.freelancer_id IS NOT NULL
  AND p.status IN ('In Progress','Submitted')
  AND NOT EXISTS (SELECT 1 FROM milestones m WHERE m.project_id=p.id);

INSERT INTO milestones(project_id, title, amount)
SELECT p.id, 'First 50% - project start', ROUND(p.contract_amount / 2, 2)
FROM projects p
WHERE p.freelancer_id IS NOT NULL
  AND p.status IN ('In Progress','Submitted')
  AND NOT EXISTS (SELECT 1 FROM milestones m WHERE m.project_id=p.id)
UNION ALL
SELECT p.id, 'Final 50% - project completion', ROUND(p.contract_amount - ROUND(p.contract_amount / 2, 2), 2)
FROM projects p
WHERE p.freelancer_id IS NOT NULL
  AND p.status IN ('In Progress','Submitted')
  AND NOT EXISTS (SELECT 1 FROM milestones m WHERE m.project_id=p.id);

INSERT INTO faq(keywords, answer)
SELECT 'payment,adai,gari,pesa,wallet,escrow', 'Demo mein client pehle 50% apne wallet se escrow mein fund karta hai. Kaam approve hone par freelancer ko 90% internal wallet credit milta hai; 10% platform fee ledger mein record hoti hai. Yeh demo hai: real card/bank payments aur withdrawals abhi connected nahin.'
WHERE NOT EXISTS (SELECT 1 FROM faq WHERE keywords='payment,adai,gari,pesa,wallet,escrow');
INSERT INTO faq(keywords, answer)
SELECT 'dispute,tanaza,jhagra,masla,shikayat', 'Dashboard se funded milestone ke liye dispute kholo. Dispute resolve hone tak escrow freeze rahega. Admin release, refund ya 50/50 split ka faisla kar sakta hai.'
WHERE NOT EXISTS (SELECT 1 FROM faq WHERE keywords='dispute,tanaza,jhagra,masla,shikayat');
INSERT INTO faq(keywords, answer)
SELECT 'milestone,stage,marhala,hissa,payment', 'Freelancer hire hone par budget ke 2 milestones bante hain. Client pehle 50% escrow mein fund karta hai. Kaam approve hone par pehla hissa release hota hai; phir baqi 50% fund hota hai.'
WHERE NOT EXISTS (SELECT 1 FROM faq WHERE keywords='milestone,stage,marhala,hissa,payment');
INSERT INTO faq(keywords, answer)
SELECT 'withdraw,nikalna,bank,account', 'Filhal wallet demo hai; bank transfer ya withdrawal supported nahin. Real payment provider integrate hone se pehle demo balances ko real paisa na samjhein.'
WHERE NOT EXISTS (SELECT 1 FROM faq WHERE keywords='withdraw,nikalna,bank,account');
INSERT INTO faq(keywords, answer)
SELECT 'register,account,bana,signup', 'Register page par jao, name, email, password do, role select karo. Ek account client aur freelancer dono kaam kar sakta hai.'
WHERE NOT EXISTS (SELECT 1 FROM faq WHERE keywords='register,account,bana,signup');
INSERT INTO faq(keywords, answer)
SELECT 'apply,application,kaam,project,message,client', 'Freelancer project par apply karta hai. Client ko dashboard notification aur application milti hai. Accept hone par freelancer ko notification milti hai; client pehle 50% escrow fund karta hai, tab freelancer kaam submit kar sakta hai.'
WHERE NOT EXISTS (SELECT 1 FROM faq WHERE keywords='apply,application,kaam,project,message,client');
INSERT INTO faq(keywords, answer)
SELECT 'review,rating,stars,feedback', 'Project complete hone ke baad dono parties ek dusre ko review de sakti hain.'
WHERE NOT EXISTS (SELECT 1 FROM faq WHERE keywords='review,rating,stars,feedback');

UPDATE faq
SET answer='Demo mein client pehle 50% apne wallet se escrow mein fund karta hai. Kaam approve hone par freelancer ko 90% internal wallet credit milta hai; 10% platform fee ledger mein record hoti hai. Yeh demo hai: real card/bank payments aur withdrawals abhi connected nahin.'
WHERE keywords='payment,adai,gari,pesa,wallet,escrow';
UPDATE faq
SET answer='Dashboard se funded milestone ke liye dispute kholo. Dispute resolve hone tak escrow freeze rahega. Admin release, refund ya 50/50 split ka faisla kar sakta hai.'
WHERE keywords='dispute,tanaza,jhagra,masla,shikayat';
UPDATE faq
SET answer='Freelancer hire hone par budget ke 2 milestones bante hain. Client pehle 50% escrow mein fund karta hai. Kaam approve hone par pehla hissa release hota hai; phir baqi 50% fund hota hai.'
WHERE keywords='milestone,stage,marhala,hissa,payment';
UPDATE faq
SET answer='Filhal wallet demo hai; bank transfer ya withdrawal supported nahin. Real payment provider integrate hone se pehle demo balances ko real paisa na samjhein.'
WHERE keywords='withdraw,nikalna,bank,account';
