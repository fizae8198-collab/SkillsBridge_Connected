<?php
require '../includes/bootstrap.php';
$u = auth();

// Only admin can access
if ($u['role'] !== 'admin') {
    out(['ok' => false, 'message' => 'Admin only.'], 403);
}

$method = $_SERVER['REQUEST_METHOD'];

// GET: list all disputes
if ($method === 'GET') {
    $s = $pdo->query('SELECT d.*, p.title project_title, u.name opener_name
                      FROM disputes d
                      JOIN projects p ON p.id=d.project_id
                      JOIN users u ON u.id=d.opened_by
                      ORDER BY d.created_at DESC');
    out(['ok' => true, 'disputes' => $s->fetchAll()]);
}

$d = body();
// PATCH: resolve a dispute
if ($method === 'PATCH') {
    $id = (int)($d['id'] ?? 0);
    $decision = $d['status'] ?? '';
    $note = trim($d['admin_decision'] ?? '');

    if (!in_array($decision, ['resolved_release','resolved_refund','resolved_split','closed'], true)) {
        out(['ok' => false, 'message' => 'Invalid decision.'], 422);
    }
    if ($decision !== 'closed' && $note === '') {
        out(['ok' => false, 'message' => 'Add an explanation for the decision.'], 422);
    }

    $pdo->beginTransaction();
    try {
        $s = $pdo->prepare('SELECT * FROM disputes WHERE id=? FOR UPDATE');
        $s->execute([$id]);
        $disp = $s->fetch();
        if (!$disp) {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'Dispute not found.'], 404);
        }
        if ($disp['status'] !== 'open') {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'This dispute has already been resolved.'], 409);
        }
        if (!$disp['milestone_id'] && $decision !== 'closed') {
            $pdo->rollBack();
            out(['ok' => false, 'message' => 'This dispute has no escrow milestone to settle.'], 422);
        }
        if ($disp['milestone_id']) {
            if ($decision === 'closed') {
                $pdo->rollBack();
                out(['ok' => false, 'message' => 'A payment dispute must be released, refunded, or split.'], 422);
            }
            $s = $pdo->prepare('SELECT m.*, p.client_id, p.freelancer_id FROM milestones m JOIN projects p ON p.id=m.project_id WHERE m.id=? FOR UPDATE');
            $s->execute([$disp['milestone_id']]);
            $m = $s->fetch();
            if (!$m || $m['status'] !== 'disputed') {
                $pdo->rollBack();
                out(['ok' => false, 'message' => 'Disputed milestone is unavailable.'], 409);
            }
            $s = $pdo->prepare('SELECT user_id, balance, escrow_balance FROM wallets WHERE user_id IN (?,?) ORDER BY user_id FOR UPDATE');
            $s->execute([$m['client_id'], $m['freelancer_id']]);
            $wallets = [];
            foreach ($s->fetchAll() as $wallet) $wallets[(int)$wallet['user_id']] = $wallet;
            $clientId = (int)$m['client_id'];
            $freelancerId = (int)$m['freelancer_id'];
            if (!isset($wallets[$clientId]) || (float)$wallets[$clientId]['escrow_balance'] < (float)$m['amount']) {
                $pdo->rollBack();
                out(['ok' => false, 'message' => 'Escrow balance does not cover this dispute.'], 409);
            }

            $clientCredit = 0.0;
            $payout = 0.0;
            $fee = 0.0;
            $milestoneStatus = 'released';
            if ($decision === 'resolved_release') {
                $fee = round((float)$m['amount'] * 0.10, 2);
                $payout = (float)$m['amount'] - $fee;
            } elseif ($decision === 'resolved_refund') {
                $clientCredit = (float)$m['amount'];
                $milestoneStatus = 'refunded';
            } else {
                $clientCredit = round((float)$m['amount'] / 2, 2);
                $freelancerShare = (float)$m['amount'] - $clientCredit;
                $fee = round($freelancerShare * 0.10, 2);
                $payout = $freelancerShare - $fee;
                $milestoneStatus = 'split';
            }

            $pdo->prepare('UPDATE wallets SET escrow_balance=escrow_balance-?, balance=balance+? WHERE user_id=?')
                ->execute([$m['amount'], $clientCredit, $clientId]);
            if ($payout > 0) {
                $pdo->prepare('INSERT INTO wallets(user_id,balance) VALUES(?,?) ON DUPLICATE KEY UPDATE balance=balance+?')
                    ->execute([$freelancerId, $payout, $payout]);
            }
            $pdo->prepare('UPDATE milestones SET status=? WHERE id=?')->execute([$milestoneStatus, $m['id']]);

            if ($clientCredit > 0) {
                $pdo->prepare('INSERT INTO transactions(user_id,project_id,milestone_id,type,amount,balance_after,note) VALUES(?,?,?,"refund",?,?,?)')
                    ->execute([$clientId, $m['project_id'], $m['id'], $clientCredit, (float)$wallets[$clientId]['balance'] + $clientCredit, 'Dispute refund']);
            }
            if ($payout > 0) {
                $pdo->prepare('INSERT INTO transactions(user_id,project_id,milestone_id,type,amount,balance_after,note) VALUES(?,?,?,"escrow_release",?,?,?)')
                    ->execute([$freelancerId, $m['project_id'], $m['id'], $payout, (float)($wallets[$freelancerId]['balance'] ?? 0) + $payout, 'Dispute settlement payout']);
            }
            if ($fee > 0) {
                $pdo->prepare('INSERT INTO platform_ledger(project_id,milestone_id,amount,note) VALUES(?,?,?,?)')
                    ->execute([$m['project_id'], $m['id'], $fee, '10% commission on dispute payout']);
                $pdo->prepare('INSERT INTO transactions(user_id,project_id,milestone_id,type,amount,balance_after,note) VALUES(?,?,?,"fee",?,?,?)')
                    ->execute([$clientId, $m['project_id'], $m['id'], $fee, (float)$wallets[$clientId]['balance'], 'Platform fee on dispute payout']);
            }

            if ($decision === 'resolved_refund') {
                $pdo->prepare("UPDATE milestones SET status='refunded' WHERE project_id=? AND status='pending'")
                    ->execute([$m['project_id']]);
                $pdo->prepare("UPDATE projects SET status='Cancelled' WHERE id=?")
                    ->execute([$m['project_id']]);
            }
            notify($clientId, 'dispute_resolved', 'Admin resolved dispute #' . $id . ': ' . $decision . '.');
            notify($freelancerId, 'dispute_resolved', 'Admin resolved dispute #' . $id . ': ' . $decision . '.');
            $s = $pdo->prepare("SELECT COUNT(*) FROM milestones WHERE project_id=? AND status NOT IN ('released','split')");
            $s->execute([$m['project_id']]);
            if ((int)$s->fetchColumn() === 0) {
                $pdo->prepare("UPDATE projects SET status='Completed' WHERE id=?")->execute([$m['project_id']]);
            }
        }

        $pdo->prepare('UPDATE disputes SET status=?, admin_decision=?, resolved_by=?, resolved_at=NOW() WHERE id=?')
            ->execute([$decision, $note, $u['id'], $id]);

        $pdo->commit();
        out(['ok' => true, 'message' => 'Dispute resolved.']);
    } catch (Exception $e) {
        if ($pdo->inTransaction()) $pdo->rollBack();
        out(['ok' => false, 'message' => 'Could not resolve dispute. Please try again.'], 500);
    }
}

out(['ok' => false, 'message' => 'Method not allowed.'], 405);