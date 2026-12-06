# Emberlyn — Production Launch & Operations Guide

Brand: **Emberlyn** · *The moments between us.* · Emerald `#10B981`

This guide covers deployment, monitoring, backups, app-store launch and the
scalability roadmap for the 10-phase Emberlyn platform.

---

## 1. Production Architecture

```
Mobile App (React Native + Expo)
        │  HTTPS
        ▼
Nginx (TLS, static /storage) ──► PHP-FPM 8.3 ──► MySQL 8 (utf8mb4, InnoDB)
        │                                │
        ▼                                ▼
Object Storage (S3/R2 — future)     Queue Workers (php bin/worker.php)
CDN (images)                        Analytics Snapshot (php bin/snapshot.php)
                                    Referral/Subscription services
```

- **Backend:** pure Core PHP, PSR-4 autoloader, front controller at
  `backend/public/index.php`. Nginx rewrites all requests to it.
- **Queue:** MySQL-backed `notification_queue` consumed by `bin/worker.php`
  (horizontal scaling via atomic claim).
- **Secrets:** all in `.env` (JWT secret, DB creds, `VAULT_KEK`,
  `DEEPSEEK_API_KEY`, `FCM_SERVER_KEY`).

### Environments
- **Local / dev:** `php -S 0.0.0.0:7000 -t public public/index.php`
- **Staging:** same deployment as prod behind a private DNS; `APP_ENV=staging`.
- **Production:** Nginx + PHP-FPM + MySQL, HTTPS, nightly backups.

### Cron (production)
```cron
* * * * *  php /srv/emberlyn/backend/bin/worker.php --all
0 0 * * *  php /srv/emberlyn/backend/bin/snapshot.php
0 2 * * *  /srv/emberlyn/deploy/backup.sh
```

---

## 2. Monitoring & Alerting

| Signal | Source | Alert threshold |
| --- | --- | --- |
| API p95 latency | access logs / APM | > 500 ms |
| PHP-FPM 5xx rate | error logs | > 1% |
| Queue backlog | `notification_queue` pending count | > 10k |
| AI response time | `ai_usage.latency_ms` | avg > 5 s |
| Notification delivery | `notification_queue.sent` vs total | < 95% |
| Storage usage | filesystem + `vault_items` growth | > 80% disk |
| DB connections / slow queries | MySQL status | slow log growing |

**Suggested tooling:** Prometheus + Grafana (metrics), Sentry (PHP errors),
Loki/ELK (centralized logs with rotation + 30-day retention), PagerDuty/Opsgenie
for page routing. Every queue row, admin action and vault access is already
audited in-app (`vault_access_logs`, `admin_logs`, `engagement_events_log`).

---

## 3. Backup & Disaster Recovery

`deploy/backup.sh` (nightly): MySQL dump + media archive + vault blob archive,
pruning after 30 days. `deploy/restore.sh` restores DB + storage and reloads
PHP-FPM.

- **Vault:** files are AES-256-GCM at rest; the wrapped master keys live in
  `vault_keys` (in the SQL dump), so restoring DB + blobs preserves decryptability.
- **RPO:** ≤ 24 h (daily full). For tighter RPO, add binlog replication.
- **RTO:** ~30 min (restore + reload).
- **DR:** replicate backups to a second region/object store.

---

## 4. Security Hardening (recap)

- JWT HS256 + revocable sessions; bcrypt passwords; rate limiting everywhere.
- Strict pair-ownership on every module; vault = AES-256-GCM + per-couple
  wrapped master keys + unlock tokens + audit log.
- AI: prompt-injection heuristics, PII redaction, per-pair hourly budgets.
- Payments: provider-agnostic layer; webhook secret + idempotent references.
- TLS only; `VAULT_KEK` and secrets never in code; no public vault URLs.

---

## 5. App Store Launch Checklist

### Pre-launch
- [ ] Privacy policy + Terms of Service (required by both stores)
- [ ] App icons (1024×1024), splash, screenshot set (6.7" + 5.5")
- [ ] Feature graphic (Play) / App Preview (iOS)
- [ ] Content rating questionnaire (social networking category)
- [ ] TestFlight / Play internal testing with 20+ beta couples
- [ ] Crash + analytics SDKs, support email, FAQ

### Compliance (couple data is sensitive)
- [ ] Data retention + export ("export my data") + deletion
- [ ] AI/vault disclosures; consent for DeepSeek + FCM
- [ ] GDPR / CCPA-friendly: no unnecessary collection, encrypted storage
- [ ] Kids safety: age gate 17+ (relationship app)

### Onboarding & retention
- [ ] Invite-code pairing flow polished
- [ ] Push permission prompt at the right moment
- [ ] Empty states everywhere point to a first action
- [ ] Referral code shown in-app (`Referral` screen)

### Post-launch
- [ ] Analytics dashboards live (DAU/WAU/MAU/revenue/retention)
- [ ] Subscription prices + IAP products (Apple/Google) configured
- [ ] Rollout plan: soft launch in one market, then expand

---

## 6. Performance Targets

| Metric | Target |
| --- | --- |
| API p95 response | < 200 ms avg |
| App cold start | < 2 s |
| Notification delivery | < 10 s |
| AI response | < 5 s avg |

**Optimizations:** query indexes throughout, context caching
(`ai_context_store`), cached finance reports, notification queue batching,
CDN for media thumbnails, lazy lists + offline cache in the app.

---

## 7. Scalability Roadmap (1M → 10M users)

1. **1M users (single DB + workers):** current architecture holds with indexes,
   the MySQL-backed queue, and Nginx caching. Add Redis for session/rate-limit
   offload and object storage (S3/R2) for media.
2. **5M users (read replicas + sharding readiness):** add MySQL read replicas
   for analytics/reads; partition `analytics_events`, `notification_queue`,
   and `ai_usage` by month; move media to S3/CDN.
3. **10M users (scale-out):** shard couples by `couple_id` (pair data is
   naturally partitionable); extract modules (chat, AI, finance) behind a
   service layer (the existing service classes are already the seam); event
   bus → Kafka for analytics; vector DB (Qdrant/pgvector) for AI memory.

The provider-agnostic seams built across all phases — `LLMProviderService`,
`PaymentService`, `MediaUploader`, `EventDispatcher`, `NotificationService` —
let these layers be replaced with managed infrastructure without rewriting
feature code.
