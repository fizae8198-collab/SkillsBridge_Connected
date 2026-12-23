<?php
require '../includes/bootstrap.php';
$u = auth();
$method = $_SERVER['REQUEST_METHOD'];

// GET: return wallet balance and recent transactions
if ($method === 'GET') {
    $s = $pdo->prepare('SELECT balance, escrow_balance FROM wallets WHERE user_id=?');
    $s->execute([$u['id']]);
    $w = $s->fetch();
    if (!$w) {
        $pdo->prepare('INSERT INTO wallets(user_id) VALUES(?)')->execute([$u['id']]);
        $w = ['balance' => 0, 'escrow_balance' => 0];
    }
    $s = $pdo->prepare('SELECT * FROM transactions WHERE user_id=? ORDER BY created_at DESC LIMIT 20');
    $s->execute([$u['id']]);
    out(['ok' => true, 'balance' => $w['balance'], 'escrow' => $w['escrow_balance'], 'transactions' => $s->fetchAll()]);
}

$d = body();
$action = $d['action'] ?? '';

// Action: deposit money into wallet (demo top-up)
if ($action === 'deposit') {
    $amount = (float)($d['amount'] ?? 0);
    if ($amount <= 0) out(['ok' => false, 'message' => 'Enter a valid amount.'], 422);

    $pdo->beginTransaction();
    try {
        $pdo->prepare('INSERT INTO wallets(user_id, balance) VALUES(?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?')
            ->execute([$u['id'], $amount, $amount]);
        $s = $pdo->prepare('SELECT balance FROM wallets WHERE user_id=?');
        $s->execute([$u['id']]);
        $bal = (float)$s->fetchColumn();
        $pdo->prepare('INSERT INTO transactions(user_id, type, amount, balance_after, note) VALUES(?, "deposit", ?, ?, ?)')
            ->execute([$u['id'], $amount, $bal, 'Wallet top-up (demo)']);
        $pdo->commit();
        out(['ok' => true, 'message' => "Added $amount PKR to wallet.", 'balance' => $bal]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(['ok' => false, 'message' => 'Could not add demo funds. Please try again.'], 500);
    }
}

// Action: client funds a milestone into escrow
if ($action === 'fund') {
    $mid = (int)($d['milestone_id'] ?? 0);
    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT m.*, p.client_id, p.freelancer_id FROM milestones m JOIN projects p ON p.id=m.project_id WHERE m.id=? FOR UPDATE');
        $s->execute([$mid]);
        $m = $s->fetch();
        if (!$m) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Milestone not found.'], 404);
        }
        if ((int)$m['client_id'] !== (int)$u['id']) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Only the project client can fund.'], 403);
        }
        if ($m['status'] !== 'pending' || !$m['freelancer_id']) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Milestone is not available for funding.'], 409);
        }
        $s = $pdo->prepare("SELECT COUNT(*) FROM milestones WHERE project_id=? AND id<? AND status NOT IN ('released','split')");
        $s->execute([$m['project_id'], $mid]);
        if ((int)$s->fetchColumn() > 0) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Complete and release the previous milestone before funding this one.'], 409);
        }
        $s = $pdo->prepare('SELECT balance FROM wallets WHERE user_id=? FOR UPDATE');
        $s->execute([$u['id']]);
        $bal = (float)($s->fetchColumn() ?: 0);
        if ($bal < (float)$m['amount']) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Insufficient balance. Add demo funds to your wallet first.'], 400);
        }
        $pdo->prepare('UPDATE wallets SET balance = balance - ?, escrow_balance = escrow_balance + ? WHERE user_id=?')
            ->execute([$m['amount'], $m['amount'], $u['id']]);
        $pdo->prepare('UPDATE milestones SET status="funded" WHERE id=?')->execute([$mid]);
        $pdo->prepare('INSERT INTO transactions(user_id, project_id, milestone_id, type, amount, balance_after, note) VALUES(?,?,?,"escrow_fund",?,?,?)')
            ->execute([$u['id'], $m['project_id'], $mid, $m['amount'], $bal - (float)$m['amount'], 'Milestone funded into escrow']);
        notify((int)$m['freelancer_id'], 'milestone_funded', 'Client funded milestone #' . $mid . '. You may start or continue the work.');
        $pdo->commit();
        out(['ok' => true, 'message' => 'Funds moved to escrow. Freelancer can now start work.']);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(['ok' => false, 'message' => 'Could not fund milestone. Please try again.'], 500);
    }
}

// Action: client releases milestone payment to freelancer
if ($action === 'release') {
    $mid = (int)($d['milestone_id'] ?? 0);
    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT m.*, p.client_id, p.freelancer_id FROM milestones m JOIN projects p ON p.id=m.project_id WHERE m.id=? FOR UPDATE');
        $s->execute([$mid]);
        $m = $s->fetch();
        if (!$m) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Milestone not found.'], 404);
        }
        if ((int)$m['client_id'] !== (int)$u['id']) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Only the project client can release payment.'], 403);
        }
        if ($m['status'] !== 'submitted' || !$m['freelancer_id']) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Freelancer has not submitted this funded milestone.'], 409);
        }
        $s = $pdo->prepare('SELECT user_id, balance, escrow_balance FROM wallets WHERE user_id IN (?,?) ORDER BY user_id FOR UPDATE');
        $s->execute([$m['client_id'], $m['freelancer_id']]);
        $wallets = [];
        foreach ($s->fetchAll() as $wallet) $wallets[(int)$wallet['user_id']] = $wallet;
        if (!isset($wallets[(int)$m['client_id']]) || (float)$wallets[(int)$m['client_id']]['escrow_balance'] < (float)$m['amount']) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Escrow balance does not cover this milestone. Contact an administrator.'], 409);
        }
        $fee = round((float)$m['amount'] * 0.10, 2);
        $payout = (float)$m['amount'] - $fee;
        $pdo->prepare('UPDATE wallets SET escrow_balance = escrow_balance - ? WHERE user_id=?')
            ->execute([$m['amount'], $m['client_id']]);
        $pdo->prepare('INSERT INTO wallets(user_id, balance) VALUES(?, ?) ON DUPLICATE KEY UPDATE balance = balance + ?')
            ->execute([$m['freelancer_id'], $payout, $payout]);
        $pdo->prepare('UPDATE milestones SET status="released" WHERE id=?')->execute([$mid]);

        $freelancerBalance = (float)($wallets[(int)$m['freelancer_id']]['balance'] ?? 0) + $payout;
        $pdo->prepare('INSERT INTO transactions(user_id, project_id, milestone_id, type, amount, balance_after, note) VALUES(?,?,?,"escrow_release",?,?,?)')
            ->execute([$m['freelancer_id'], $m['project_id'], $mid, $payout, $freelancerBalance, 'Milestone payout after 10% fee']);
        $pdo->prepare('INSERT INTO transactions(user_id, project_id, milestone_id, type, amount, balance_after, note) VALUES(?,?,?,"fee",?,?,?)')
            ->execute([$m['client_id'], $m['project_id'], $mid, $fee, $wallets[(int)$m['client_id']]['balance'], 'Platform fee 10%']);
        if ($fee > 0) {
            $pdo->prepare('INSERT INTO platform_ledger(project_id, milestone_id, amount, note) VALUES(?,?,?,?)')
                ->execute([$m['project_id'], $mid, $fee, '10% commission on released milestone']);
        }

        notify((int)$m['freelancer_id'], 'payment_released', "Payment released: $payout PKR received for milestone #$mid");
        $s = $pdo->prepare("SELECT COUNT(*) FROM milestones WHERE project_id=? AND status NOT IN ('released','split')");
        $s->execute([$m['project_id']]);
        if ((int)$s->fetchColumn() === 0) {
            $pdo->prepare("UPDATE projects SET status='Completed' WHERE id=?")->execute([$m['project_id']]);
            notify((int)$m['client_id'], 'project_completed', 'All milestones are released; this project is complete.');
            notify((int)$m['freelancer_id'], 'project_completed', 'All milestones are released; this project is complete.');
        }

        $pdo->commit();
        out(['ok' => true, 'message' => "Payment released. Freelancer received $payout PKR (fee $fee PKR)."]);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(['ok' => false, 'message' => 'Could not release payment. Please try again.'], 500);
    }
}

out(['ok' => false, 'message' => 'Unknown action.'], 400);