<?php

/**
 * Planos e assinaturas.
 * O plano gratuito vale como padrao para todos os usuarios sem assinatura paga ativa.
 */
class Plans
{
    /** Plano gratuito (preco zero). */
    public static function free(): ?array
    {
        $p = Db::one("SELECT * FROM plans WHERE code = 'free' ORDER BY id ASC LIMIT 1");
        if ($p) {
            return $p;
        }
        return Db::one('SELECT * FROM plans WHERE price = 0 ORDER BY sort ASC, id ASC LIMIT 1');
    }

    /**
     * Plano efetivo do usuario.
     * Retorna plan, subscription (paga), pending e flags de acesso/anuncios.
     */
    /** Marca como expiradas as assinaturas pagas vencidas. */
    public static function expireDue(): int
    {
        try {
            $st = Db::q("UPDATE subscriptions SET status = 'expired' WHERE status = 'active' AND expires_at IS NOT NULL AND expires_at <= NOW()");
            return $st->rowCount();
        } catch (Throwable $e) {
            return 0;
        }
    }

    /**
     * Ativa (ou renova) uma assinatura paga a partir de um pagamento aprovado.
     * Renovacao antes do vencimento preserva os dias restantes.
     */
    public static function activatePaid(int $userId, int $planId, ?int $paymentId = null, ?float $amount = null): array
    {
        $plan = Db::one('SELECT * FROM plans WHERE id = ? AND is_active = 1', [$planId]);
        if (!$plan || (float) $plan['price'] <= 0) {
            throw new RuntimeException('Plano pago invalido.');
        }
        $days = (int) $plan['period_days'];
        if ($days <= 0) {
            throw new RuntimeException('Plano sem periodo de validade definido.');
        }

        // Assinatura ativa atual (para renovacao).
        $current = Db::one(
            "SELECT id, expires_at FROM subscriptions WHERE user_id = ? AND status = 'active' AND plan_id = ? ORDER BY id DESC LIMIT 1",
            [$userId, $planId]
        );
        // Se houver outra assinatura ativa de plano diferente, expira.
        Db::q("UPDATE subscriptions SET status = 'expired' WHERE user_id = ? AND status = 'active' AND plan_id <> ?", [$userId, $planId]);

        $base = time();
        if ($current && !empty($current['expires_at']) && strtotime((string) $current['expires_at']) > $base) {
            $base = strtotime((string) $current['expires_at']);
        }
        $expiresAt = date('Y-m-d H:i:s', $base + ($days * 86400));
        $startedAt = date('Y-m-d H:i:s');

        // Reaproveita assinatura pendente do mesmo plano, senao cria.
        $pending = Db::one(
            "SELECT id FROM subscriptions WHERE user_id = ? AND plan_id = ? AND status = 'pending' ORDER BY id DESC LIMIT 1",
            [$userId, $planId]
        );
        if ($pending) {
            Db::update('subscriptions', [
                'status' => 'active',
                'started_at' => $startedAt,
                'expires_at' => $expiresAt,
            ], 'id = ?', [(int) $pending['id']]);
            $subId = (int) $pending['id'];
        } else {
            $subId = Db::insert('subscriptions', [
                'user_id' => $userId,
                'plan_id' => $planId,
                'status' => 'active',
                'started_at' => $startedAt,
                'expires_at' => $expiresAt,
            ]);
        }

        if ($paymentId) {
            Db::update('payments', [
                'subscription_id' => $subId,
                'status' => 'approved',
                'processed_at' => date('Y-m-d H:i:s'),
            ], 'id = ?', [$paymentId]);
        }

        try {
            Db::insert('audit_log', [
                'user_id' => $userId,
                'admin_id' => null,
                'action' => 'subscription_activated',
                'entity' => 'subscription',
                'entity_id' => $subId,
                'details' => json_encode(['plan_id' => $planId, 'payment_id' => $paymentId, 'amount' => $amount, 'expires_at' => $expiresAt], JSON_UNESCAPED_UNICODE),
            ]);
        } catch (Throwable $e) {
            // Auditoria nunca bloqueia a ativacao.
        }

        return ['subscription_id' => $subId, 'expires_at' => $expiresAt, 'plan' => $plan];
    }

    public static function current(int $userId): array
    {
        if ($userId > 0) {
            self::expireDue();
        }
        $paid = null;
        if ($userId > 0) {
            $paid = Db::one(
                "SELECT s.id AS subscription_id, s.started_at, s.expires_at, s.status AS subscription_status,
                        p.*
                 FROM subscriptions s
                 JOIN plans p ON p.id = s.plan_id
                 WHERE s.user_id = ? AND s.status = 'active'
                   AND (s.expires_at IS NULL OR s.expires_at > NOW())
                   AND p.is_active = 1 AND p.price > 0
                 ORDER BY p.price DESC, s.id DESC LIMIT 1",
                [$userId]
            );
        }
        if ($paid) {
            return [
                'plan' => $paid,
                'subscription' => $paid,
                'pending' => null,
                'is_paid' => true,
                'active' => true,
                'show_ads' => false,
            ];
        }

        $pending = null;
        if ($userId > 0) {
            $pending = Db::one(
                "SELECT s.id, s.status, s.created_at, p.id AS plan_id, p.name AS plan_name, p.price
                 FROM subscriptions s JOIN plans p ON p.id = s.plan_id
                 WHERE s.user_id = ? AND s.status = 'pending'
                 ORDER BY s.id DESC LIMIT 1",
                [$userId]
            );
        }
        $free = self::free();
        return [
            'plan' => $free,
            'subscription' => null,
            'pending' => $pending,
            'is_paid' => false,
            'active' => $free ? ((int) $free['is_active'] === 1) : true,
            'show_ads' => $free ? ((int) $free['show_ads'] === 1) : true,
        ];
    }

    /** Formato publico de um plano. */
    public static function publicRow(array $p): array
    {
        return [
            'id' => (int) $p['id'],
            'code' => $p['code'],
            'name' => $p['name'],
            'description' => $p['description'],
            'price' => (float) $p['price'],
            'period_days' => (int) $p['period_days'],
            'period_label' => self::periodLabel((int) $p['period_days']),
            'benefits' => array_values(array_filter(array_map('trim', preg_split('/\r?\n/', (string) $p['benefits'])))),
            'show_ads' => (int) $p['show_ads'] === 1,
            'is_active' => (int) $p['is_active'] === 1,
        ];
    }

    public static function periodLabel(int $days): string
    {
        if ($days <= 0) {
            return 'Sem prazo';
        }
        if ($days % 365 === 0) {
            return $days / 365 === 1 ? 'Anual' : ($days / 365) . ' anos';
        }
        if ($days % 30 === 0) {
            return $days / 30 === 1 ? 'Mensal' : ($days / 30) . ' meses';
        }
        return $days . ' dias';
    }
}
