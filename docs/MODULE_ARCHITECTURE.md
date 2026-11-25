# EDUVERSE — Module Architecture

> **Scope:** Phase 2 boundaries and module inventory | **Status:** Approved to continue design; implementation remains gated by completion and approval of Phases 3–6

---

## Module Dependency Diagram

```mermaid
graph TD
    SHARED[Shared Infrastructure / Contracts]

    ID[1. Identity]
    AC[2. Access Control]
    TN[3. Tenancy]
    DM[4. Domain Management]
    MK[5. Marketplace]
    IM[6. Instructor Management]
    CM[7. Course Management]
    LE[8. Learning Engine]
    VM[9. Video Management]
    AE[10. Assessment Engine]
    PM[11. Parent Management]
    AT[12. Attendance]
    SC[13. Scheduling]
    PY[14. Payments]
    SB[15. SaaS Billing]
    MF[16. Marketplace Finance]
    TG[17. Telegram]
    NT[18. Notifications]
    AN[19. Analytics]
    AU[20. Audit]
    FM[21. File Management]
    SY[22. System Configuration]

    SHARED --> ID
    SHARED --> TN
    SHARED --> SY
    SHARED --> FM
    ID --> AC
    TN --> DM
    TN --> AC
    ID --> IM
    TN --> IM
    AC --> IM
    TN --> CM
    AC --> CM
    IM --> CM
    FM --> CM
    TN --> MK
    CM --> MK
    AC --> MK
    CM --> LE
    AC --> LE
    CM --> VM
    FM --> VM
    AC --> VM
    CM --> AE
    AC --> AE
    ID --> PM
    LE --> PM
    AE --> PM
    AT --> PM
    SC --> PM
    ID --> SC
    TN --> SC
    AC --> SC
    SC --> AT
    AC --> AT
    ID --> PY
    TN --> PY
    AC --> PY
    PY --> SB
    TN --> SB
    PY --> MF
    IM --> MF
    AC --> MF
    TN --> FM
    AC --> FM
    ID --> TG
    TG --> NT
    AC --> NT
    SY --> NT
    LE --> AN
    AT --> AN
    PY --> AN
    TN --> AN
    SHARED --> AU
    SY --> DM
    SY --> TN
    SY --> FM

    ID -. OtpRequested .-> NT
    PY -. PaymentVerified .-> CM
    PY -. PaymentVerified .-> SB
    PY -. PaymentVerified .-> MF
    PY -. PaymentVerified .-> NT
    LE -. LessonCompleted .-> PM
    LE -. LessonCompleted .-> AN
    AE -. AssessmentGraded .-> LE
    AE -. AssessmentGraded .-> PM
    AE -. AssessmentGraded .-> AN
    AT -. AttendanceMarked .-> NT
    SC -. SessionScheduled .-> NT
    ID -. Sensitive identity events .-> AU
    TN -. Tenant lifecycle events .-> AU
    AC -. Authorization events .-> AU
    CM -. Course lifecycle events .-> AU
    PY -. Payment lifecycle events .-> AU
    MF -. Finance lifecycle events .-> AU
```

Solid arrows mean the target consumes a published contract owned by the source. Dashed arrows are asynchronous domain-event flows; they do not imply a direct service dependency. The diagram is a first-pass boundary proposal, not a package-level dependency map. Cross-module dependencies must be reviewed to remove cycles and keep ownership clear before implementation.

---

## Module 1 — Identity

**Responsibility:** User registration, OTP, WebAuthn/Passkeys, session management, device management, account recovery.

| Item | Detail |
|---|---|
| **Models** | `User`, `PhoneVerification`, `WebAuthnCredential`, `UserDevice`, `LoginSession` |
| **Tables** | `users`, `phone_verifications`, `webauthn_challenges`, `webauthn_credentials`, `user_devices`, `login_sessions` |
| **Services** | `OtpService`, `WebAuthnService`, `PasskeyService`, `SessionService`, `RecoveryService` |
| **Controllers** | `AuthController`, `OtpController`, `PasskeyController`, `SessionController` |
| **Events** | `UserRegistered`, `UserLoggedIn`, `DeviceAdded`, `DeviceRevoked`, `AccountRecovered` |
| **Jobs** | `SendOtpSms` |
| **API** | OTP/passkey registration, authentication, and recovery endpoints; `GET /auth/sessions`, `DELETE /auth/sessions/{id}`, `DELETE /auth/sessions`, `GET /auth/passkeys`, `DELETE /auth/passkeys/{id}` |
| **Dependencies** | Shared; OTP delivery is requested asynchronously through a notification contract |
| **Tests** | OTP flow, WebAuthn registration/assertion, device revocation, session expiry, recovery |

---

## Module 2 — Access Control

**Responsibility:** Role and permission management. Users hold different roles per tenant.

| Item | Detail |
|---|---|
| **Models** | `Role`, `Permission`, `UserTenantRole`, `RolePermission` |
| **Tables** | `roles`, `permissions`, `role_permissions`, `user_tenant_roles`, `user_platform_roles` |
| **Services** | `RoleService`, `PermissionService`, `AccessGate` |
| **Policies** | Per-module resource policies (e.g. `CoursePolicy`, `PaymentPolicy`) |
| **Events** | `RoleAssigned`, `RoleRevoked`, `PermissionChanged` |
| **API** | `GET /access/roles`, `POST /tenant/members/{id}/roles`, `DELETE /tenant/members/{id}/roles/{role_id}` |
| **Dependencies** | Identity, Tenancy |
| **Tests** | Role inheritance, cross-tenant isolation, permission boundary |

---

## Module 3 — Tenancy

**Responsibility:** Tenant lifecycle, context resolution, branding, feature entitlements.

| Item | Detail |
|---|---|
| **Models** | `Tenant`, `TenantBranding`, `TenantSettings`, `TenantFeatureFlag` |
| **Tables** | `tenants`, `tenant_branding`, `tenant_settings`, `tenant_feature_flags` |
| **Services** | `TenantService`, `TenantContextService`, `TenantProvisioningService`, `FeatureFlagService` |
| **Middleware** | `TenantResolutionMiddleware`, `EnforceTenantIsolation` |
| **Events** | `TenantCreated`, `TenantSuspended`, `TenantActivated` |
| **API** | `POST /platform/tenants`, `GET /platform/tenants/{id}`, `GET /tenant/settings`, `PUT /tenant/settings`, `GET /tenant/branding` |
| **Dependencies** | Identity, Shared; domain resolution and subscription changes integrate through published contracts/events |
| **Tests** | Cross-tenant data isolation (automated), context injection, feature flag gating |

---

## Module 4 — Domain Management

**Responsibility:** Multi-domain routing — main, subdomain, path-based, custom domains. Verification.

| Item | Detail |
|---|---|
| **Models** | `TenantDomain` |
| **Tables** | `tenant_domains`, `tenant_path_routes`, `tenant_verifications` |
| **Services** | `DomainResolutionService`, `DomainVerificationService` |
| **Events** | `CustomDomainAdded`, `DomainVerified`, `DomainRemoved` |
| **API** | `GET /tenant/domains`, `POST /tenant/domains`, `POST /tenant/domains/{id}/verify`, `DELETE /tenant/domains/{id}`, `POST /tenant/path-routes`, `POST /tenant/verifications` |
| **Dependencies** | Tenancy |
| **Tests** | Domain resolution accuracy, subdomain isolation, custom domain verification |

---

## Module 5 — Marketplace

**Responsibility:** Public course discovery, search, categories, subjects, reviews, ratings.

| Item | Detail |
|---|---|
| **Models** | `Subject`, `Category`, `Tag`, `CourseReview`, `CourseRating` |
| **Tables** | `subjects`, `categories`, `tags`, `course_tags`, `course_reviews`, `course_ratings` |
| **Services** | `SearchService`, `CategoryService`, `ReviewService` |
| **Controllers** | `MarketplaceController`, `SearchController`, `ReviewController` |
| **Events** | `ReviewPosted`, `ReviewModerated` |
| **API** | `GET /marketplace/courses`, `GET /marketplace/courses/{id}`, `GET /marketplace/categories`, `POST /courses/{id}/reviews` |
| **Dependencies** | Course Management, Tenancy, Access Control |
| **Tests** | Search relevance, tenant-scoped results, review moderation |

---

## Module 6 — Instructor Management

**Responsibility:** Teacher profiles, verification, payout info, onboarding.

| Item | Detail |
|---|---|
| **Models** | `Instructor`, `InstructorProfile`, `InstructorVerification` |
| **Tables** | `instructors`, `instructor_profiles`, `instructor_verifications` |
| **Services** | `InstructorService`, `InstructorVerificationService` |
| **Events** | `InstructorApproved`, `InstructorSuspended`, `PayoutRequested` |
| **API** | `GET /instructor/profile`, `PUT /instructor/profile`, `GET /instructor/payout-account`, `PUT /instructor/payout-account`, `GET /instructor/earnings` |
| **Dependencies** | Identity, Access Control, Tenancy; publishes instructor/payout events |
| **Tests** | Verification flow, payout eligibility rules |

---

## Module 7 — Course Management

**Responsibility:** Course CRUD, sections, lessons, resources, publishing workflow, enrollment.

| Item | Detail |
|---|---|
| **Models** | `Course`, `CourseSection`, `Lesson`, `LessonResource`, `CourseEnrollment` |
| **Tables** | `courses`, `course_sections`, `lessons`, `lesson_resources`, `course_enrollments` |
| **Services** | `CourseService`, `LessonService`, `EnrollmentService`, `PublishingService` |
| **Policies** | `CoursePolicy`, `LessonPolicy`, `EnrollmentPolicy` |
| **Events** | `CoursePublished`, `CourseUnpublished`, `StudentEnrolled`, `StudentUnenrolled` |
| **API** | `POST /courses`, `PATCH /courses/{id}`, `GET /courses/{id}/sections`, `POST /courses/{id}/sections`, `POST /sections/{id}/lessons`, `PATCH /lessons/{id}`, `POST /courses/{id}/publish`, `POST /courses/{id}/archive`, `POST /courses/{id}/enrollments` |
| **Dependencies** | Instructor Management, Access Control, File Management |
| **Tests** | Publishing validation, enrollment gating, lesson access control |

---

## Module 8 — Learning Engine

**Responsibility:** Lesson progress, learning history, completion tracking, certificates.

| Item | Detail |
|---|---|
| **Models** | `LessonProgress`, `LearningSession`, `CourseCertificate` |
| **Tables** | `lesson_progress`, `learning_sessions`, `course_certificates` |
| **Services** | `ProgressService`, `CertificateService`, `LearningHistoryService` |
| **Events** | `LessonCompleted`, `CourseCompleted`, `CertificateIssued` |
| **Jobs** | `GenerateCertificate` |
| **API** | `POST /lessons/{id}/progress`, `GET /student/certificates`, `GET /certificates/{id}/verify` |
| **Dependencies** | Course Management, Access Control; consumes assessment outcomes through a published contract/event |
| **Tests** | Progress persistence, completion criteria, certificate generation, public verification |

---

## Module 9 — Video Management

**Responsibility:** Provider-abstracted video layer. YouTube embeds + private HLS upload pipeline.

| Item | Detail |
|---|---|
| **Models** | `VideoAsset`, `VideoPlaybackSession`, `VideoAccessLog` |
| **Tables** | `video_assets`, `video_playback_sessions`, `video_access_logs` |
| **Services** | `VideoProviderFactory`, `YouTubeVideoService`, `PrivateVideoService`, `PlaybackTokenService`, `VideoProcessingService` |
| **Contracts** | `VideoProviderInterface` |
| **Jobs** | `ProcessVideoUpload`, `EncodeVideoToHls`, `PushVideoToCdn` |
| **Events** | `VideoUploaded`, `VideoProcessingComplete`, `VideoProcessingFailed` |
| **API** | `POST /videos`, `GET /videos/{id}`, `POST /videos/{id}/playback-sessions` |
| **Dependencies** | File Management, Course Management |
| **Tests** | Token expiry enforcement, provider switching, access log completeness |

---

## Module 10 — Assessment Engine

**Responsibility:** Quizzes, tests, homework. Grading, results, deadline enforcement.

| Item | Detail |
|---|---|
| **Models** | `Assessment`, `AssessmentQuestion`, `AssessmentSubmission`, `SubmissionAnswer`, `Homework`, `HomeworkSubmission` |
| **Tables** | `assessments`, `assessment_questions`, `assessment_submissions`, `submission_answers`, `homeworks`, `homework_submissions`, `homework_submission_files` |
| **Services** | `AssessmentService`, `GradingService`, `HomeworkService` |
| **Events** | `AssessmentSubmitted`, `AssessmentGraded`, `HomeworkSubmitted`, `HomeworkGraded` |
| **API** | `GET /lessons/{id}/assessments`, `POST /lessons/{id}/assessments`, `PATCH /assessments/{id}`, `POST /assessments/{id}/submissions`, `GET /submissions/{id}`, `POST /submissions/{id}/grade`, `POST /homeworks`, `POST /homeworks/{id}/submissions`, `POST /homework-submissions/{id}/grade` |
| **Dependencies** | Course Management, Access Control |
| **Tests** | Grading accuracy, deadline enforcement, re-attempt logic |

---

## Module 11 — Parent Management

**Responsibility:** Parent-child linking, dashboard data aggregation, weekly reports.

| Item | Detail |
|---|---|
| **Models** | `ParentProfile`, `ParentChildLink` |
| **Tables** | `parent_profiles`, `parent_child_links`, `parent_link_tokens` |
| **Services** | `ParentDashboardService`, `WeeklyReportService`, `ChildProgressService` |
| **Events** | `ParentLinked`, `ParentUnlinked` |
| **Jobs** | `GenerateWeeklyParentReport` |
| **API** | `GET /parent/children`, `POST /parent/children/link-requests`, `GET /parent/children/{id}/progress`, `GET /parent/children/{id}/attendance`, `GET /parent/children/{id}/results`, `GET /parent/children/{id}/timetable` |
| **Dependencies** | Identity, Access Control; reads approved summaries/events from Learning, Assessment, Attendance, and Scheduling |
| **Tests** | Link verification, data isolation (parent sees only own children), report accuracy |

---

## Module 12 — Attendance

**Responsibility:** Class attendance tracking, absence alerts.

| Item | Detail |
|---|---|
| **Models** | `AttendanceRecord`, `AttendanceSession` |
| **Tables** | `attendance_sessions`, `attendance_records` |
| **Services** | `AttendanceService`, `AbsenceAlertService` |
| **Events** | `AttendanceMarked`, `StudentAbsent` |
| **API** | `POST /schedule-sessions/{id}/attendance`, `GET /students/{id}/attendance` |
| **Dependencies** | Scheduling, Access Control; publishes attendance events for downstream consumers |
| **Tests** | Duplicate prevention, absence alert triggering, teacher-only marking |

---

## Module 13 — Scheduling

**Responsibility:** Class schedules, timetables, upcoming lesson reminders.

| Item | Detail |
|---|---|
| **Models** | `Schedule`, `ScheduleSession` |
| **Tables** | `schedules`, `schedule_sessions` |
| **Services** | `ScheduleService`, `TimetableService`, `ReminderService` |
| **Events** | `SessionScheduled`, `SessionCancelled`, `SessionRescheduled` |
| **Jobs** | `SendLessonReminder` |
| **API** | `GET /schedules`, `POST /schedules`, `GET /student/timetable`, `GET /teacher/timetable` |
| **Dependencies** | Tenancy, Access Control; publishes schedule events for downstream consumers |
| **Tests** | Conflict detection, reminder scheduling accuracy, timezone handling |

---

## Module 14 — Payments

**Responsibility:** Click, Payme, manual payment processing. Webhooks, idempotency, ledger.

| Item | Detail |
|---|---|
| **Models** | `PaymentIntent`, `Payment`, `PaymentTransaction`, `Refund`, `PaymentWebhookLog` |
| **Tables** | `payment_intents`, `payments`, `payment_transactions`, `payment_webhook_logs`, `refunds`, `manual_payment_proofs`, `idempotency_records` |
| **Services** | `PaymentService`, `ClickProvider`, `PaymeProvider`, `ManualProvider`, `RefundService`, `WebhookVerificationService` |
| **Contracts** | `PaymentProviderInterface` |
| **Events** | `PaymentInitiated`, `PaymentCompleted`, `PaymentFailed`, `RefundRequested`, `RefundProcessed` |
| **Jobs** | `ProcessPaymentWebhook`, `RetryFailedPayment` |
| **API** | `POST /payment-intents`, `POST /webhooks/click`, `POST /webhooks/payme`, `POST /manual-payment-proofs`, `POST /platform/manual-payment-proofs/{id}/confirm`, `POST /payments/{id}/refunds`, `GET /payments` |
| **Dependencies** | Identity, Tenancy, Access Control; publishes verified payment events |
| **Tests** | Webhook signature validation, idempotency, duplicate prevention, refund flow |

---

## Module 15 — SaaS Billing

**Responsibility:** Tenant subscription plans, renewals, plan limits, feature entitlements.

| Item | Detail |
|---|---|
| **Models** | `Plan`, `PlanFeature`, `TenantSubscription`, `SubscriptionRenewal` |
| **Tables** | `plans`, `currencies`, `plan_prices`, `plan_features`, `tenant_subscriptions`, `subscription_renewals`, `tenant_feature_flags` |
| **Services** | `SubscriptionService`, `PlanLimitService`, `EntitlementService` |
| **Events** | `SubscriptionCreated`, `SubscriptionRenewed`, `SubscriptionExpired`, `SubscriptionCancelled` |
| **Jobs** | `RenewSubscription`, `NotifyExpiringSubscriptions` |
| **API** | `GET /tenant/plans`, `POST /tenant/subscription-intents`, `GET /tenant/subscription` |
| **Dependencies** | Payments, Tenancy |
| **Tests** | Plan limit enforcement, renewal job accuracy, downgrade behavior |

---

## Module 16 — Marketplace Finance

**Responsibility:** Commission calculations, instructor payout management, financial ledger.

| Item | Detail |
|---|---|
| **Models** | `CommissionRule`, `InstructorPayoutAccount`, `InstructorEarning`, `PayoutBatch`, `LedgerAccount`, `LedgerTransaction`, `LedgerEntry` |
| **Tables** | `commission_rules`, `instructor_payout_accounts`, `instructor_earnings`, `payout_batches`, `payout_batch_items`, `ledger_accounts`, `ledger_transactions`, `ledger_entries` |
| **Services** | `CommissionService`, `PayoutService`, `LedgerService` |
| **Events** | `CommissionCalculated`, `PayoutBatchCreated`, `PayoutProcessed` |
| **API** | `GET /finance/payouts`, `POST /finance/payouts/{id}/process`, `GET /instructor/earnings` |
| **Dependencies** | Payments, Instructor Management |
| **Tests** | Commission calculation accuracy, ledger balance, payout reconciliation |

---

## Module 17 — Telegram

**Responsibility:** Bot account linking, notification delivery, guardian verification, idempotency.

| Item | Detail |
|---|---|
| **Models** | `TelegramAccount`, `TelegramLinkToken`, `TelegramMessage` |
| **Tables** | `telegram_accounts`, `telegram_link_tokens`, `telegram_messages`, `outbox_messages` |
| **Services** | `TelegramBotService`, `TelegramLinkService`, `TelegramNotificationService` |
| **Events** | `TelegramAccountLinked`, `TelegramMessageSent`, `TelegramMessageFailed` |
| **Jobs** | `SendTelegramNotification`, `RetryFailedTelegramMessage` |
| **API** | `POST /telegram/link-tokens`, `GET /telegram/account`, `DELETE /telegram/account`, `POST /webhooks/telegram` |
| **Dependencies** | Identity; account linking emits events consumed by notification workflows |
| **Tests** | Link token expiry, duplicate send prevention, delivery log completeness |

---

## Module 18 — Notifications

**Responsibility:** Event-driven notification dispatch engine. Email, SMS, Telegram, in-app.

| Item | Detail |
|---|---|
| **Models** | `Notification`, `NotificationPreference`, `NotificationLog` |
| **Tables** | `notifications`, `notification_preferences`, `notification_logs` |
| **Services** | `NotificationDispatcher`, `NotificationPreferenceService` |
| **Contracts** | `NotificationChannelInterface` |
| **Events** | `NotificationSent`, `NotificationFailed` |
| **Jobs** | `DispatchNotification` |
| **API** | `GET /notifications`, `PATCH /notifications/{id}`, `GET /notification-preferences`, `PUT /notification-preferences` |
| **Dependencies** | Telegram delivery contract |
| **Tests** | Channel routing, preference respect, retry behavior, idempotency |

---

## Module 19 — Analytics

**Responsibility:** Learning analytics, revenue reporting, tenant dashboards, platform-wide admin metrics.

| Item | Detail |
|---|---|
| **Models** | `AnalyticsEvent`, `DailyMetricSnapshot` |
| **Tables** | `analytics_events`, `daily_metric_snapshots` |
| **Services** | `AnalyticsIngestionService`, `AnalyticsQueryService`, `ReportBuilderService` |
| **Jobs** | `AggregateMetrics` |
| **API** | `GET /analytics/overview` |
| **Dependencies** | Published domain-event contracts and tenant-scoped read models |
| **Tests** | Metric aggregation accuracy, tenant data isolation |

---

## Module 20 — Audit

**Responsibility:** Immutable audit trail for all sensitive operations across all modules.

| Item | Detail |
|---|---|
| **Models** | `AuditLog` |
| **Tables** | `audit_logs` |
| **Services** | `AuditService` |
| **Listeners** | Subscribes to all sensitive events platform-wide |
| **API** | `GET /platform/audit-logs`, `GET /tenant/audit-logs` |
| **Dependencies** | Shared event bus |
| **Tests** | Log immutability, completeness across all recorded actions |

---

## Module 21 — File Management

**Responsibility:** File uploads, storage abstraction (local/S3/CDN), secure access, orphan cleanup.

| Item | Detail |
|---|---|
| **Models** | `FileAsset` |
| **Tables** | `file_assets` |
| **Services** | `FileStorageService`, `FileAccessService`, `FileCleanupService` |
| **Contracts** | `StorageDriverInterface` |
| **Jobs** | `ProcessFileUpload`, `CleanOrphanedFiles` |
| **API** | `POST /files/upload`, `GET /files/{id}`, `DELETE /files/{id}` |
| **Dependencies** | Shared, Tenancy, Access Control; offers file-storage/access contracts to other modules |
| **Tests** | Storage driver switching, access permission enforcement, cleanup |

---

## Module 22 — System Configuration

**Responsibility:** Global and tenant-level config, feature flags, provider settings.

| Item | Detail |
|---|---|
| **Models** | `SystemConfig`, `FeatureFlag` |
| **Tables** | `system_configs`, `feature_flags` |
| **Services** | `ConfigService`, `FeatureFlagService` |
| **API** | `GET /platform/configuration`, `PATCH /platform/configuration/{key}` |
| **Dependencies** | Shared; publishes configuration/feature-flag contracts |
| **Tests** | Config hierarchy (global vs tenant override), feature flag effects |
