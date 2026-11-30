<?php

/**
 * Child process for ConcurrentSerialReservationTest. Boots the app against the
 * MySQL database given in the environment and calls the real services, starting
 * at a shared instant so the processes really overlap.
 *
 *   create  <admin_id> <start_at> <university_id> <tier_id> <batches>
 *   deliver <admin_id> <start_at> <batch_id> <office_id>
 *   export  <admin_id> <start_at> <batch_id>
 *   payment <admin_id> <start_at> <office_id> <amount> <receipt_no>
 *   decide  <admin_id> <start_at> <verification_id> <approved|rejected>
 *   credit  <admin_id> <start_at> <student_id> <course_id>
 *   report  <admin_id> <start_at> <report_id> <WARN|HIDE_CARD|CLOSE>
 *   demote  <admin_id> <start_at> <target_admin_id>     (admin_id = the acting super admin)
 *   review  <admin_id> <start_at> <fraud_alert_id>
 *   activate <admin_id> <start_at> <student_id> <serial> <code> <device_id>   (admin_id unused)
 *   pick     <admin_id> <start_at> <student_id> <subscription_id> <course_id>    (admin_id unused)
 *   addtask  <admin_id> <start_at> <student_id> <subscription_id> <definition_id> (admin_id unused)
 *   book     <admin_id> <start_at> <patient_id> <task_id>                         (admin_id unused)
 *   accept|reject|scancel <admin_id> <start_at> <student_id> <booking_id>         (admin_id unused)
 *   pcancel  <admin_id> <start_at> <patient_id> <booking_id>                      (admin_id unused)
 *   expire   <admin_id> <start_at>        (runs bookings:expire, prints how many it expired)
 *   mfa      <admin_id> <start_at> <challenge> <code|-> <recovery_code|->          (admin_id unused)
 *
 * Exit codes: 0 = success, 3 = refused by a business rule (prints the error code),
 * 1 = unexpected failure. Never prints codes or download links.
 */

use App\Exceptions\ApiException;
use App\Models\Admin;
use App\Models\Batch;
use App\Models\FraudAlert;
use App\Models\Office;
use App\Models\PatientReport;
use App\Models\Student;
use App\Models\VerificationRequest;
use App\Services\Admin\AdminUserService;
use App\Services\Admin\BatchLifecycleService;
use App\Services\Admin\MonitoringService;
use App\Services\Admin\BatchService;
use App\Services\Admin\OfficeLedgerService;
use App\Services\Admin\ReportService;
use App\Services\Admin\StudentService;
use App\Services\Admin\VerificationService;
use App\Services\App\CardActivationService;
use App\Services\App\StudentCreditService;
use App\Services\App\StudentTaskService;
use App\Services\Booking\BookingService;
use App\Services\Booking\CourseProgressService;
use App\Models\Patient;
use Illuminate\Contracts\Console\Kernel;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

[, $mode, $adminId, $startAt] = $argv;
$args = array_slice($argv, 4);
$admin = Admin::findOrFail((int) $adminId);

while (microtime(true) < (float) $startAt) {
    usleep(500);
}

// Fail loudly: an uncaught exception under the app's handler can still exit 0.
try {
    switch ($mode) {
        case 'create':
            [$universityId, $tierId, $batches] = $args;
            for ($i = 0; $i < (int) $batches; $i++) {
                $app->make(BatchService::class)->create([
                    'university_id' => (int) $universityId,
                    'tier_id' => (int) $tierId,
                    'quantity' => random_int(1, 25),
                ], $admin);
            }
            break;

        case 'deliver':
            [$batchId, $officeId] = $args;
            $app->make(BatchLifecycleService::class)->deliver(Batch::findOrFail((int) $batchId), (int) $officeId, $admin);
            break;

        case 'export':
            [$batchId] = $args;
            $app->make(BatchLifecycleService::class)->export(Batch::findOrFail((int) $batchId), 'CSV', $admin);
            break;

        case 'payment':
            [$officeId, $amount, $receiptNo] = $args;
            $app->make(OfficeLedgerService::class)->recordPayment(Office::findOrFail((int) $officeId), ['amount' => (int) $amount, 'receipt_no' => $receiptNo], $admin);
            break;

        case 'decide':
            [$verificationId, $decision] = $args;
            $app->make(VerificationService::class)->decide(VerificationRequest::findOrFail((int) $verificationId), [
                'decision' => $decision,
                'reason' => $decision === 'rejected' ? 'image_unclear' : null,
            ], $admin);
            break;

        case 'credit':
            [$studentId, $courseId] = $args;
            $app->make(StudentService::class)->grantManualCredit(Student::findOrFail((int) $studentId), [
                'course_id' => (int) $courseId, 'reason' => 'qr_unreadable', 'ticket_ref' => "RACE-{$courseId}",
            ], $admin);
            break;

        case 'report':
            [$reportId, $action] = $args;
            $app->make(ReportService::class)->act(PatientReport::findOrFail((int) $reportId), $action, $admin);
            break;

        case 'demote':
            [$targetId] = $args;
            $app->make(AdminUserService::class)->update(Admin::findOrFail((int) $targetId), ['role' => 'auditor'], $admin);
            break;

        case 'review':
            [$alertId] = $args;
            $app->make(MonitoringService::class)->reviewAlert(FraudAlert::findOrFail((int) $alertId), null, $admin);
            break;

        case 'activate':
            [$studentId, $serial, $code, $device] = $args;
            $result = $app->make(CardActivationService::class)->activate(Student::findOrFail((int) $studentId), [
                'serial' => $serial, 'code' => $code, 'method' => 'qr', 'device_id' => $device,
            ], '127.0.0.1');
            if (! $result->success) {
                echo $result->code; // failures are results, not exceptions
                exit(3);
            }
            break;

        case 'pick':
            [$studentId, $subscriptionId, $courseId] = $args;
            $app->make(StudentCreditService::class)->pickCourse(Student::findOrFail((int) $studentId), (int) $subscriptionId, (int) $courseId);
            break;

        case 'addtask':
            [$studentId, $subscriptionId, $definitionId] = $args;
            $app->make(StudentTaskService::class)->add(Student::findOrFail((int) $studentId), (int) $subscriptionId, [
                'definition_id' => (int) $definitionId, 'description' => 'Concurrent add of one template', 'required_patients' => 1,
            ]);
            break;

        case 'book':
            [$patientId, $taskId] = $args;
            $app->make(BookingService::class)->create(Patient::findOrFail((int) $patientId), (int) $taskId);
            break;

        case 'accept':
        case 'reject':
        case 'scancel':
            [$studentId, $bookingId] = $args;
            $service = $app->make(BookingService::class);
            $student = Student::findOrFail((int) $studentId);
            match ($mode) {
                'accept' => $service->accept($student, (int) $bookingId),
                'reject' => $service->reject($student, (int) $bookingId, 'Race reject'),
                'scancel' => $service->cancelByStudent($student, (int) $bookingId, 'Race cancel'),
            };
            break;

        case 'recompute':
            [$courseId] = $args;
            $app->make(CourseProgressService::class)->recomputeCourse((int) $courseId, 1);
            break;

        case 'pcancel':
            [$patientId, $bookingId] = $args;
            $app->make(BookingService::class)->cancelByPatient(Patient::findOrFail((int) $patientId), (int) $bookingId, 'Race cancel');
            break;

        case 'mfa':
            [$challenge, $code, $recovery] = $args;
            $app->make(\App\Services\Admin\AdminAuthService::class)->completeMfa($challenge, $code === '-' ? null : $code, $recovery === '-' ? null : $recovery);
            break;

        case 'expire':
            $app->make(Kernel::class)->call('bookings:expire');
            preg_match('/Expired (\d+)/', $app->make(Kernel::class)->output(), $m);
            echo $m[1] ?? 'none';
            break;

        default:
            throw new InvalidArgumentException("unknown mode {$mode}");
    }
} catch (ApiException $e) {
    echo $e->errorCode;
    exit(3);
} catch (Throwable $e) {
    fwrite(STDERR, get_class($e).' (code '.$e->getCode().'): '.strtok($e->getMessage(), "\n")."\n");
    exit(1);
}

exit(0);
