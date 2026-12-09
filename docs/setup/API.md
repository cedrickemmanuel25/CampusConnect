# Référence de l'API — CAMPUS CONNECT `/api/v1`

Générée depuis `php artisan route:list` le 2026-12-07 (228 opérations), complétée depuis (239 opérations au 2026-12-08 : routes secondaires de KNOWN_ISSUES §G1, §G2, §H1 et §K1). Colonne « Exigence » : référence du catalogue du cahier (§ routes et contrats) ; vide = route technique ou secondaire nécessaire à un écran validé (voir KNOWN_ISSUES §D).
Erreurs : `{"error":{"code","message","fields","request_id"}}`. Contexte local : `/institutions/{institution}/…` exige un contexte actif sur cet établissement ; central : contexte central. Les permissions sont revérifiées à chaque requête ; une capacité Web est refusée au jeton natif.

Codes d'interruption interprétés par les clients : 403 `CONTEXT_REVOKED` / `CONTEXT_SUSPENDED` / `WEB_ONLY` → ACC-14 ; 503 `MAINTENANCE` (mode maintenance `php artisan down`) / `SERVICE_UNAVAILABLE` → ACC-15 (KNOWN_ISSUES §I et §J).

## Public (11)

| Méthode | Chemin | Exigence | Permission | Contrôles | Action |
|---|---|---|---|---|---|
| POST | `/auth/email/verify` |  | public | débit public | EmailVerificationController@verify |
| POST | `/auth/register` | F-AUTH-01 | public | débit public | RegistrationController@register (création de compte depuis ACC-07, réponse neutre, KNOWN_ISSUES §G1) |
| POST | `/auth/activate` | F-AUTH-01 | public | débit public | RegistrationController@activate (lien d'activation → ACC-05, ouvre la session, KNOWN_ISSUES §G1) |
| POST | `/auth/invitations/preview` | F-ENS-01 | public | débit public | InvitationActivationController@preview (aperçu du lien d'invitation, KNOWN_ISSUES §G1) |
| POST | `/auth/invitations/activate` | F-ENS-01 | public | débit public | InvitationActivationController@activate (invité sans compte : compte, acceptation, session, KNOWN_ISSUES §G1) |
| POST | `/auth/login` | F-AUTH-02 | public | débit login | AuthController@login |
| POST | `/auth/password/reset` | F-AUTH-03 | public | débit public | PasswordController@reset |
| POST | `/auth/password/reset-requests` | F-AUTH-03 | public | débit public | PasswordController@requestReset |
| GET | `/files/{id}/content` |  | URL signée temporaire (vérifiée par le contrôleur) | débit public-read | FileController@download |
| GET | `/health` |  | public |  | HealthController |
| POST | `/public/contact-requests` | F-PUB-02 | public | débit public-read/public | PublicSiteController@contact |
| GET | `/public/content` | F-CEN-04 | public | débit public-read | PublicContentController@published |
| POST | `/public/document-verifications` | F-DOC-03 | public | débit public-read/public | DocumentController@verify |
| GET | `/public/institutions` | F-PUB-01 | public | débit public-read | PublicSiteController@index |
| GET | `/public/institutions/{slug}` | F-PUB-01 | public | débit public-read | PublicSiteController@show |

## Authentification et compte (40)

| Méthode | Chemin | Exigence | Permission | Contrôles | Action |
|---|---|---|---|---|---|
| POST | `/applications/{id}/events` | F-PRO-03 | — |  | CareerController@event |
| POST | `/auth/context` | F-AUTH-02 | — |  | AuthController@selectContext |
| GET | `/auth/contexts` | F-AUTH-02 | — |  | AuthController@contexts |
| POST | `/auth/devices` |  | — |  | AuthController@registerDevice |
| POST | `/auth/devices/revoke` |  | — |  | AuthController@revokeDevice |
| POST | `/auth/email/verification-notification` |  | — | débit public | EmailVerificationController@send |
| POST | `/auth/logout` | F-AUTH-05 | — |  | AuthController@logout |
| GET | `/auth/me` | F-AUTH-02 | — |  | AuthController@me |
| GET | `/auth/membership-requests` | F-AUTH-01 | — |  | MembershipRequestController@mine (route secondaire, demandes du compte connecté pour ACC-08, KNOWN_ISSUES §G2) |
| POST | `/auth/membership-requests` | F-AUTH-01 | — | débit public | MembershipRequestController@store |
| GET | `/auth/sessions` | F-AUTH-05 | — |  | AuthController@sessions |
| DELETE | `/auth/sessions/{id}` | F-AUTH-05 | — |  | AuthController@revokeSession |
| GET | `/career-guides` |  | — |  | CareerController@guides |
| POST | `/career-guides` |  | — |  | CareerController@storeGuide |
| POST | `/career-guides/{id}/status` |  | — |  | CareerController@guideStatus |
| GET | `/companies` |  | — |  | CareerController@companies |
| POST | `/companies` |  | — | débit public | CareerController@storeCompany |
| POST | `/companies/{id}/verification` | F-PRO-01 | — |  | CareerController@verify |
| GET | `/me/applications` | F-PRO-03 | — |  | CareerController@applications |
| PUT | `/me/avatar` |  | — |  | ProfileController@avatar (route secondaire ACC-09, KNOWN_ISSUES §H1) |
| DELETE | `/me/avatar` |  | — |  | ProfileController@removeAvatar (route secondaire ACC-09, KNOWN_ISSUES §H1) |
| GET | `/me/companies` |  | — |  | CareerController@myCompanies |
| POST | `/me/files` |  | — |  | FileController@storeAccount |
| GET | `/me/memberships` |  | — |  | ProfileController@memberships (route secondaire ACC-09, lecture seule, KNOWN_ISSUES §H1) |
| GET | `/me/notification-preferences` |  | — |  | NotificationController@preferences |
| PUT | `/me/notification-preferences` | F-NTF-02 | — |  | NotificationController@updatePreferences |
| GET | `/me/notifications` | F-NTF-01 | — |  | NotificationController@index |
| POST | `/me/notifications/{id}/read` | F-NTF-02 | — |  | NotificationController@read |
| POST | `/me/notifications/read-all` |  | — |  | NotificationController@readAll |
| GET | `/me/profile` |  | — |  | ProfileController@show (route secondaire ACC-09, KNOWN_ISSUES §H1) |
| PATCH | `/me/profile` | F-AUTH-05 | — | débit public | ProfileController@update (e-mail et téléphone, route secondaire ACC-09, KNOWN_ISSUES §H1) |
| GET | `/me/professional-profile` |  | — |  | CareerController@profile |
| PUT | `/me/professional-profile` | F-PRO-02 | — |  | CareerController@updateProfile |
| GET | `/offers` |  | — |  | CareerController@offers |
| POST | `/offers` | F-PRO-01 | — |  | CareerController@storeOffer |
| GET | `/offers/{id}` |  | — |  | CareerController@offer |
| POST | `/offers/{id}/applications` | F-PRO-02 | — | idempotent | CareerController@apply |
| POST | `/offers/{id}/status` |  | — |  | CareerController@offerStatus |
| GET | `/support/tickets` | F-SUP-01 | — |  | SupportController@index (`status` accepte une liste séparée par des virgules ; chaque ticket porte `institution_name`, KNOWN_ISSUES §L1) |
| POST | `/support/tickets` | F-SUP-01 | — | idempotent · débit public | SupportController@store |
| GET | `/support/tickets/{id}` | F-SUP-01 | — |  | SupportController@show (chaque échange porte `mine`, KNOWN_ISSUES §L1) |
| POST | `/support/tickets/{id}/events` | F-SUP-01, F-SUP-02 | — |  | SupportController@event (`body` facultatif pour `status=closed`, KNOWN_ISSUES §L1) |

## Établissement (contexte local) (149)

| Méthode | Chemin | Exigence | Permission | Contrôles | Action |
|---|---|---|---|---|---|
| GET | `/institutions/{institution}/academic-structure` | F-ORG-01 | structure.read,structure.manage |  | AcademicStructureController |
| GET | `/institutions/{institution}/admissions` | F-PAR-01 | admission.manage |  | AdmissionController@index |
| POST | `/institutions/{institution}/admissions` | F-PAR-01 | admission.manage | idempotent | AdmissionController@store |
| POST | `/institutions/{institution}/admissions/{id}/decisions` | F-PAR-01 | admission.manage |  | AdmissionController@decide |
| POST | `/institutions/{institution}/announcements` | F-ANN-01 | announcements.publish | idempotent | AnnouncementController@store |
| POST | `/institutions/{institution}/announcements/{id}/withdraw` | F-ANN-01 | announcements.publish |  | AnnouncementController@withdraw |
| GET | `/institutions/{institution}/assessments` |  | assessments.manage |  | AssessmentController@index |
| POST | `/institutions/{institution}/assessments` | F-EXA-01 | assessments.manage | idempotent | AssessmentController@store |
| POST | `/institutions/{institution}/assessments/{id}/attempts` | F-EXA-01, F-EXA-03 | student.self.read |  | AssessmentController@startAttempt |
| POST | `/institutions/{institution}/assessments/{id}/publish` | F-EXA-01, F-EXA-02 | assessments.manage |  | AssessmentController@publish |
| PUT | `/institutions/{institution}/assessments/{id}/questions` | F-EXA-02 | assessments.manage |  | AssessmentController@putQuestions |
| GET | `/institutions/{institution}/attendance-corrections` |  | attendance.approve |  | AttendanceController@corrections |
| POST | `/institutions/{institution}/attendance-corrections/{id}/decision` | F-ASS-02 | attendance.approve |  | AttendanceController@decideCorrection |
| GET | `/institutions/{institution}/attendance-justifications` | F-ASS-04 | attendance.justification.review |  | AttendanceController@justifications |
| POST | `/institutions/{institution}/attendance-justifications/{id}/decision` | F-ASS-04 | attendance.justification.review |  | AttendanceController@decideJustification |
| POST | `/institutions/{institution}/attendance-records/{id}/corrections` | F-ASS-02 | attendance.record |  | AttendanceController@proposeCorrection |
| GET | `/institutions/{institution}/attendance-reports` | F-ASS-04 | attendance.report |  | AttendanceController@report |
| PUT | `/institutions/{institution}/campus-assignments` | F-CAM-02 | campus.assign |  | CampusController@assign |
| GET | `/institutions/{institution}/campuses` | F-CAM-01 | campus.manage,campus.assign,structure.read |  | CampusController@index |
| POST | `/institutions/{institution}/campuses` | F-CAM-01 | campus.manage | idempotent | CampusController@store |
| PATCH | `/institutions/{institution}/campuses/{id}` | F-CAM-01 | campus.manage |  | CampusController@update |
| GET | `/institutions/{institution}/community-groups` |  | community.participate,community.groups.manage |  | CommunityController@index |
| POST | `/institutions/{institution}/community-groups` | F-COM-01 | community.participate,community.groups.manage | idempotent | CommunityController@store |
| POST | `/institutions/{institution}/community-groups/{id}/memberships` | F-COM-01 | community.participate,community.groups.manage |  | CommunityController@membership |
| GET | `/institutions/{institution}/community-groups/{id}/posts` |  | community.participate,community.groups.manage |  | CommunityController@posts |
| POST | `/institutions/{institution}/community-groups/{id}/posts` | F-COM-01, F-COM-02 | community.participate | idempotent | CommunityController@storePost |
| POST | `/institutions/{institution}/contact-blocks` | F-MSG-03 | messaging.use |  | MessagingController@block |
| GET | `/institutions/{institution}/conversations` |  | messaging.use |  | MessagingController@index |
| POST | `/institutions/{institution}/conversations` | F-MSG-01 | messaging.use |  | MessagingController@store |
| DELETE | `/institutions/{institution}/conversations/{id}/membership` | F-MSG-03 | messaging.use |  | MessagingController@leave |
| GET | `/institutions/{institution}/conversations/{id}/messages` | F-MSG-02 | messaging.use |  | MessagingController@messages |
| POST | `/institutions/{institution}/conversations/{id}/messages` | F-MSG-01, F-MSG-02 | messaging.use |  | MessagingController@send |
| GET | `/institutions/{institution}/course-assignments` |  | assignment.manage |  | CourseAssignmentController@index |
| POST | `/institutions/{institution}/course-assignments` | F-ORG-03 | assignment.manage |  | CourseAssignmentController@store |
| POST | `/institutions/{institution}/course-assignments/{id}/end` | F-ORG-03 | assignment.manage |  | CourseAssignmentController@end |
| GET | `/institutions/{institution}/course-assignments/{id}/roster` | F-ENS-02 | teaching.self |  | TeacherController@roster |
| GET | `/institutions/{institution}/courses/{id}/resources` | F-RES-02 | resources.read,resources.manage |  | ResourceController@courseResources |
| GET | `/institutions/{institution}/curricula` |  | structure.read,curriculum.manage |  | CurriculumController@index |
| POST | `/institutions/{institution}/curricula` | F-ORG-02 | curriculum.manage |  | CurriculumController@store |
| GET | `/institutions/{institution}/curricula/{id}` |  | structure.read,curriculum.manage |  | CurriculumController@show |
| POST | `/institutions/{institution}/curricula/{id}/publish` | F-ORG-02 | curriculum.manage |  | CurriculumController@publish |
| GET | `/institutions/{institution}/document-templates` | F-DOC-01 | document.template.manage,document.template.approve |  | DocumentController@templates |
| POST | `/institutions/{institution}/document-templates` | F-DOC-01 | document.template.manage |  | DocumentController@storeTemplate |
| POST | `/institutions/{institution}/document-templates/{id}/approve` | F-DOC-01 | document.template.approve |  | DocumentController@approveTemplate |
| POST | `/institutions/{institution}/enrollments` | F-ETU-02 | student.manage,enrollment.manage | idempotent | StudentController@enroll |
| GET | `/institutions/{institution}/enrollments/{id}/study-contract` | F-PAR-02 | — |  | PathController@showContract |
| PUT | `/institutions/{institution}/enrollments/{id}/study-contract` | F-PAR-02 | enrollment.manage |  | PathController@putContract |
| GET | `/institutions/{institution}/entitlements` |  | institution.settings.manage |  | CommercialController@localEntitlements |
| GET | `/institutions/{institution}/events` |  | — |  | AnnouncementController@events |
| POST | `/institutions/{institution}/events` | F-ANN-02 | events.manage | idempotent | AnnouncementController@storeEvent |
| POST | `/institutions/{institution}/events/{id}/cancel` | F-ANN-02 | events.manage |  | AnnouncementController@cancelEvent |
| DELETE | `/institutions/{institution}/events/{id}/registrations` |  | community.participate |  | AnnouncementController@unregister |
| POST | `/institutions/{institution}/events/{id}/registrations` | F-ANN-02 | community.participate |  | AnnouncementController@register |
| POST | `/institutions/{institution}/files` |  | — |  | FileController@storeLocal |
| POST | `/institutions/{institution}/files/{id}/access` | F-RES-02 | — |  | FileController@access |
| GET | `/institutions/{institution}/grade-batches` |  | grades.enter,grades.validate,grades.publish |  | GradeController@index |
| GET | `/institutions/{institution}/grade-batches/{id}` |  | grades.enter,grades.validate,grades.publish |  | GradeController@show |
| PUT | `/institutions/{institution}/grade-batches/{id}/grades` | F-NOT-01 | grades.enter |  | GradeController@saveGrades |
| POST | `/institutions/{institution}/grade-batches/{id}/publish` | F-NOT-02 | grades.publish |  | GradeController@publish |
| POST | `/institutions/{institution}/grade-batches/{id}/submit` | F-NOT-01 | grades.submit |  | GradeController@submit |
| POST | `/institutions/{institution}/grade-batches/{id}/validate` | F-NOT-02 | grades.validate |  | GradeController@validateBatch |
| GET | `/institutions/{institution}/grade-corrections` |  | grades.correction.decide |  | GradeController@corrections |
| POST | `/institutions/{institution}/grade-corrections/{id}/decision` | F-NOT-03 | grades.correction.decide |  | GradeController@decideCorrection |
| POST | `/institutions/{institution}/grades/{id}/corrections` | F-NOT-03 | grades.correction.request |  | GradeController@requestCorrection |
| GET | `/institutions/{institution}/grading-rules` |  | lmd.rule.manage,lmd.rule.approve |  | GradingRuleController@index |
| POST | `/institutions/{institution}/grading-rules` | F-LMD-01 | lmd.rule.manage |  | GradingRuleController@store |
| POST | `/institutions/{institution}/grading-rules/{id}/approve` | F-LMD-01 | lmd.rule.approve |  | GradingRuleController@approve |
| POST | `/institutions/{institution}/grading-rules/{id}/simulate` | F-LMD-01 | lmd.rule.manage |  | GradingRuleController@simulate |
| POST | `/institutions/{institution}/import-jobs` | F-ETU-01 | student.manage |  | ImportController@store |
| GET | `/institutions/{institution}/import-jobs/{id}` |  | student.manage |  | ImportController@show |
| POST | `/institutions/{institution}/import-jobs/{id}/confirm` | F-ETU-01 | student.manage |  | ImportController@confirm |
| GET | `/institutions/{institution}/jury-sessions` | F-LMD-02 | jury.prepare,jury.decide |  | JuryController@index |
| POST | `/institutions/{institution}/jury-sessions` | F-LMD-02 | jury.prepare |  | JuryController@store |
| GET | `/institutions/{institution}/jury-sessions/{id}` | F-LMD-02 | jury.prepare,jury.decide |  | JuryController@show |
| POST | `/institutions/{institution}/jury-sessions/{id}/approvals` | F-LMD-02, F-LMD-03 | jury.decide |  | JuryController@approve |
| POST | `/institutions/{institution}/jury-sessions/{id}/calculate` | F-LMD-02 | jury.prepare |  | JuryController@calculate |
| PUT | `/institutions/{institution}/jury-sessions/{id}/decisions` | F-LMD-03 | jury.decide |  | JuryController@decisions |
| POST | `/institutions/{institution}/jury-sessions/{id}/publish` | F-LMD-02, F-LMD-03 | jury.publish |  | JuryController@publish |
| POST | `/institutions/{institution}/jury-sessions/{id}/rectifications` | F-LMD-02, F-LMD-05 | jury.rectify |  | JuryController@rectify |
| GET | `/institutions/{institution}/library-items` | F-BIB-02 | library.file.access,library.catalog.manage |  | LibraryController@index |
| POST | `/institutions/{institution}/library-items` | F-BIB-01 | library.catalog.manage | idempotent | LibraryController@store |
| PATCH | `/institutions/{institution}/library-items/{id}` |  | library.catalog.manage |  | LibraryController@update |
| GET | `/institutions/{institution}/me/academic-history` | F-PAR-04 | student.self.read |  | PathController@history |
| GET | `/institutions/{institution}/me/announcements` | F-ANN-01 | — |  | AnnouncementController@mine |
| GET | `/institutions/{institution}/me/attendance` | F-ASS-03 | student.self.read |  | AttendanceController@mine |
| POST | `/institutions/{institution}/me/attendance/justifications` | F-ASS-03 | attendance.self.justify | idempotent | AttendanceController@justify |
| GET | `/institutions/{institution}/me/courses` | F-RES-02 | resources.read |  | ResourceController@myCourses |
| GET | `/institutions/{institution}/me/dashboard` | F-TAB-01 | dashboard.self |  | DashboardController@show |
| GET | `/institutions/{institution}/me/dashboard/preferences` | F-TAB-01 | dashboard.self |  | DashboardController@preferences |
| PUT | `/institutions/{institution}/me/dashboard/preferences` | F-TAB-02 | dashboard.self |  | DashboardController@updatePreferences |
| GET | `/institutions/{institution}/me/jury-decisions` | F-LMD-04 | student.self.read |  | JuryController@mine |
| GET | `/institutions/{institution}/me/official-documents` | F-DOC-03 | student.self.read |  | DocumentController@mine |
| GET | `/institutions/{institution}/me/results` | F-NOT-04 | student.self.read |  | GradeController@myResults |
| GET | `/institutions/{institution}/me/schedules` | F-EDT-03 | schedule.self.read |  | ScheduleController@mine |
| PATCH | `/institutions/{institution}/me/teacher-profile` | F-ENS-04 | teaching.self |  | TeacherController@updateOwnProfile |
| GET | `/institutions/{institution}/me/teaching-groups` | F-ENS-02 | teaching.self |  | TeacherController@teachingGroups |
| GET | `/institutions/{institution}/membership-requests` |  | membership.decide |  | MembershipRequestController@index |
| POST | `/institutions/{institution}/membership-requests/{id}/decisions` | F-AUTH-01 | membership.decide |  | MembershipRequestController@decide |
| GET | `/institutions/{institution}/moderation-reports` |  | moderation.review |  | ModerationController@index |
| POST | `/institutions/{institution}/moderation-reports` | F-COM-03 | moderation.report |  | ModerationController@store |
| GET | `/institutions/{institution}/moderation-reports/{id}` |  | moderation.review |  | ModerationController@show |
| POST | `/institutions/{institution}/moderation-reports/{id}/decision` | F-COM-03 | moderation.decide |  | ModerationController@decide |
| GET | `/institutions/{institution}/official-documents` | F-DOC-02 | document.issue,document.revoke |  | DocumentController@index |
| POST | `/institutions/{institution}/official-documents` | F-DOC-02 | document.issue | idempotent | DocumentController@store |
| POST | `/institutions/{institution}/official-documents/{id}/download` | F-DOC-02, F-DOC-03 | student.self.read,document.issue |  | DocumentController@download |
| POST | `/institutions/{institution}/official-documents/{id}/revoke` | F-DOC-02, F-DOC-04 | document.revoke |  | DocumentController@revoke |
| GET | `/institutions/{institution}/posts/{id}/comments` |  | community.participate,community.groups.manage |  | CommunityController@comments |
| POST | `/institutions/{institution}/posts/{id}/comments` | F-COM-02 | community.participate | idempotent | CommunityController@comment |
| POST | `/institutions/{institution}/posts/{id}/reactions` |  | community.participate |  | CommunityController@react |
| POST | `/institutions/{institution}/quiz-attempts/{id}/submit` | F-EXA-03 | student.self.read |  | AssessmentController@submitAttempt |
| POST | `/institutions/{institution}/reports` | F-STA-01 | reports.local |  | ReportController@store |
| GET | `/institutions/{institution}/reports/{id}` | F-STA-01 | reports.local |  | ReportController@show |
| PUT | `/institutions/{institution}/resource-submissions/{id}/feedback` |  | submissions.read |  | ResourceController@feedback |
| GET | `/institutions/{institution}/resources/{id}/submissions` | F-RES-03 | submissions.read,resources.read |  | ResourceController@submissions |
| POST | `/institutions/{institution}/resources/{id}/submissions` | F-RES-03 | resources.read |  | ResourceController@submit |
| GET | `/institutions/{institution}/role-assignments` |  | roles.assign |  | RoleAssignmentController@index |
| POST | `/institutions/{institution}/role-assignments` | F-AUTH-04 | roles.assign |  | RoleAssignmentController@store |
| DELETE | `/institutions/{institution}/role-assignments/{id}` | F-AUTH-04 | roles.assign |  | RoleAssignmentController@destroy |
| GET | `/institutions/{institution}/schedules` |  | schedule.manage,schedule.publish |  | ScheduleController@index |
| POST | `/institutions/{institution}/schedules` | F-EDT-01 | schedule.manage | idempotent | ScheduleController@store |
| PATCH | `/institutions/{institution}/schedules/{id}` |  | schedule.publish |  | ScheduleController@update |
| GET | `/institutions/{institution}/schedules/{id}/attendance` | F-ASS-01 | attendance.record,attendance.approve,attendance.report |  | AttendanceController@show |
| PUT | `/institutions/{institution}/schedules/{id}/attendance` | F-ASS-01, F-INST-03 | attendance.record | idempotent | AttendanceController@save |
| POST | `/institutions/{institution}/schedules/{id}/cancel` | F-EDT-01, F-EDT-02 | schedule.publish |  | ScheduleController@cancel |
| POST | `/institutions/{institution}/schedules/{id}/publish` | F-EDT-01, F-EDT-02 | schedule.publish |  | ScheduleController@publish |
| GET | `/institutions/{institution}/service-requests` | F-DEM-02 | service_requests.create,service_requests.process |  | ServiceRequestController@index |
| POST | `/institutions/{institution}/service-requests` | F-DEM-01 | service_requests.create | idempotent | ServiceRequestController@store |
| GET | `/institutions/{institution}/service-requests/{id}` | F-DEM-02 | service_requests.create,service_requests.process |  | ServiceRequestController@show |
| POST | `/institutions/{institution}/service-requests/{id}/transitions` | F-DEM-01, F-DEM-02 | service_requests.create,service_requests.process |  | ServiceRequestController@transition |
| GET | `/institutions/{institution}/service-types` |  | service_requests.create,service_requests.process |  | ServiceRequestController@types |
| POST | `/institutions/{institution}/service-types` |  | institution.settings.manage |  | ServiceRequestController@storeType |
| GET | `/institutions/{institution}/settings` |  | institution.settings.manage |  | SettingsController@show |
| PUT | `/institutions/{institution}/settings` | F-INST-03 | institution.settings.manage |  | SettingsController@update |
| GET | `/institutions/{institution}/students` | F-ETU-01 | student.manage,student.read |  | StudentController@index |
| POST | `/institutions/{institution}/students` | F-ETU-01 | student.manage | idempotent | StudentController@store |
| GET | `/institutions/{institution}/students/{id}` | F-ETU-01 | — |  | StudentController@show |
| PATCH | `/institutions/{institution}/students/{id}` | F-ETU-03 | student.manage |  | StudentController@update |
| POST | `/institutions/{institution}/students/{id}/completion` | F-ETU-01, F-PAR-05 | student.complete |  | PathController@complete |
| GET | `/institutions/{institution}/students/{id}/transitions` | F-ETU-01, F-PAR-03 | enrollment.transition |  | PathController@transitions |
| POST | `/institutions/{institution}/students/{id}/transitions` | F-ETU-01, F-PAR-03 | enrollment.transition | idempotent | PathController@transition |
| POST | `/institutions/{institution}/teacher-invitations` | F-ENS-01 | teacher.manage |  | TeacherController@invite |
| GET | `/institutions/{institution}/teachers` |  | teacher.manage,assignment.manage |  | TeacherController@index |
| PATCH | `/institutions/{institution}/teachers/{id}` |  | teacher.manage |  | TeacherController@update |
| POST | `/institutions/{institution}/teachers/{id}/deactivate` | F-ENS-03 | teacher.manage |  | TeacherController@deactivate |
| POST | `/institutions/{institution}/teaching-resources` | F-RES-01 | resources.manage | idempotent | ResourceController@store |
| POST | `/institutions/{institution}/teaching-resources/{id}/withdraw` | F-RES-01 | resources.manage |  | ResourceController@withdraw |
| GET | `/institutions/{institution}/{resource}` |  | structure.read,structure.manage |  | ReferenceController@index |
| POST | `/institutions/{institution}/{resource}` |  | structure.manage |  | ReferenceController@store |
| PATCH | `/institutions/{institution}/{resource}/{id}` |  | structure.manage |  | ReferenceController@update |

## Central (contexte central) (33)

| Méthode | Chemin | Exigence | Permission | Contrôles | Action |
|---|---|---|---|---|---|
| GET | `/central/commercial-plans` |  | central.contract.manage |  | CommercialController@plans |
| POST | `/central/commercial-plans` | F-CEN-01 | central.contract.manage |  | CommercialController@storePlan |
| PATCH | `/central/commercial-plans/{id}` |  | central.contract.manage |  | CommercialController@updatePlan |
| GET | `/central/contact-requests` | F-PUB-02 | contact.manage |  | PublicSiteController@contacts |
| PATCH | `/central/contact-requests/{id}` | F-PUB-02 | contact.manage |  | PublicSiteController@updateContact |
| GET | `/central/contracts` | F-CEN-01 | central.contract.manage |  | CommercialController@contracts |
| POST | `/central/contracts` | F-CEN-01 | central.contract.manage | idempotent | CommercialController@storeContract |
| PATCH | `/central/contracts/{id}` | F-CEN-01 | central.contract.manage |  | CommercialController@updateContract |
| GET | `/central/import-jobs` | F-CEN-05 | central.integration.retry |  | OperationsController@importJobs |
| POST | `/central/import-jobs/{id}/retry` | F-CEN-05 | central.integration.retry | idempotent | OperationsController@retryImport |
| GET | `/central/institutions` |  | institution.manage,institution.decide |  | CentralInstitutionController@index |
| POST | `/central/institutions` | F-INST-01 | institution.manage | idempotent | CentralInstitutionController@store |
| GET | `/central/institutions/{id}` |  | institution.manage,institution.decide |  | CentralInstitutionController@show |
| PATCH | `/central/institutions/{id}` | F-INST-03 | institution.manage,institution.decide |  | CentralInstitutionController@update |
| POST | `/central/institutions/{id}/decisions` | F-INST-01, F-INST-02 | institution.decide |  | CentralInstitutionController@decide |
| GET | `/central/institutions/{id}/entitlements` | F-CEN-02 | central.entitlement.manage |  | CommercialController@entitlements |
| PUT | `/central/institutions/{id}/entitlements` | F-CEN-02 | central.entitlement.manage |  | CommercialController@updateEntitlements |
| GET | `/central/metrics` | F-STA-02 | central.metrics.read |  | ReportController@metrics |
| GET | `/central/operations/health` | F-CEN-03 | central.ops.manage |  | OperationsController@health |
| POST | `/central/operations/incidents` | F-CEN-03 | central.ops.manage |  | OperationsController@storeIncident |
| PATCH | `/central/operations/incidents/{id}` | F-CEN-03 | central.ops.manage |  | OperationsController@updateIncident |
| GET | `/central/privacy-requests` | F-CEN-06 | central.privacy.review |  | PrivacyController@index |
| POST | `/central/privacy-requests` | F-CEN-06 | central.privacy.review |  | PrivacyController@store |
| POST | `/central/privacy-requests/{id}/decision` | F-CEN-06 | central.privacy.review |  | PrivacyController@decide |
| GET | `/central/public-content` |  | central.content.publish |  | PublicContentController@index |
| PUT | `/central/public-content/{key}` | F-CEN-04 | central.content.publish |  | PublicContentController@upsert |
| PUT | `/central/public-institutions/{id}` | F-PUB-03 | public.profiles.manage |  | PublicSiteController@upsertProfile |
| GET | `/central/role-approvals` |  | central.roles.delegate,central.roles.approve |  | CentralRoleController@approvals |
| POST | `/central/role-approvals` | F-CEN-07 | central.roles.delegate |  | CentralRoleController@requestApproval |
| POST | `/central/role-approvals/{id}/decision` | F-CEN-07 | central.roles.approve |  | CentralRoleController@decide |
| GET | `/central/role-assignments` |  | central.roles.delegate |  | CentralRoleController@assignments |
| POST | `/central/role-assignments` | F-CEN-07 | central.roles.delegate |  | CentralRoleController@assign |
| DELETE | `/central/role-assignments/{id}` |  | central.roles.delegate |  | CentralRoleController@revoke |
