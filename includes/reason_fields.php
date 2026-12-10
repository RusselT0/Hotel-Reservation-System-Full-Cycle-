<?php

function reasonOptions(string $context): array {
    return match ($context) {
        'guest_cancel' => ['Change of plans', 'Schedule conflict', 'Personal emergency', 'Financial reasons', 'Booked another accommodation'],
        'decline' => ['Room unavailable', 'Reservation requirements not met', 'Invalid booking information'],
        'hotel_cancel' => ['Maintenance issue', 'Facility unavailable', 'Operational issue', 'Emergency closure'],
        'reschedule' => ['Guest schedule change', 'Travel delay', 'Personal emergency', 'Hotel scheduling issue'],
        'extend_stay' => ['Extended vacation', 'Business purposes', 'Travel delay', 'Personal circumstances'],
        'reject_payment' => ['Invalid receipt', 'Unreadable screenshot', 'Reference number mismatch', 'Incorrect payment amount', 'Payment not verified'],
        'approve_cancellation' => ['Guest request accepted', 'Cancellation requirements satisfied', 'Exceptional circumstances'],
        'reject_cancellation' => ['Cancellation requirements not met', 'Guest request withdrawn'],
        'alternative_refund' => ['Guest requested another method', 'Original payment method unavailable', 'Technical issue'],
        'no_show' => ['Guest did not arrive', 'Unable to contact guest', 'Guest confirmed non-arrival'],
        'reclean' => ['Bathroom inadequately cleaned', 'Linens need replacement', 'Trash not removed', 'Surfaces inadequately cleaned', 'Cleaning incomplete'],
        'Active' => ['Account review completed', 'Staff returned to duty', 'Guest requested reactivation', 'Account issue resolved'],
        'Suspended' => ['Temporary staff leave', 'Suspected account misuse', 'Policy violation under review', 'Identity verification pending'],
        'Disabled' => ['Staff employment ended', 'Guest requested account closure', 'Account no longer needed', 'Confirmed policy violation'],
        'staff_reset' => ['Forgotten password', 'Staff requested password reset', 'Suspected credential compromise'],
    };
}

function reasonMaxBytes(string $context): int {
    return match ($context) { 'reschedule', 'extend_stay' => 250, 'alternative_refund' => 300, default => 500 };
}

function submittedReason(string $context, string $name, bool $required = true): string {
    $selected = authPost($name);
    if (!$required && $selected === '') return '';
    if ($selected === 'other') {
        $reason = trim(authPost($name.'_other'));
        if ($reason === '' || strlen($reason) > reasonMaxBytes($context)) {
            throw new RuntimeException('Enter your reason for Other within the allowed length.');
        }
        return $reason;
    }
    if (!in_array($selected, reasonOptions($context), true)) {
        throw new RuntimeException('Select a reason for this action.');
    }
    return $selected;
}

function renderReasonField(string $context, string $name, string $label = 'Reason', bool $required = true, string $suffix = '', string $value = '', ?string $selected = null): void {
    $id = 'reason-'.$context.$suffix;
    $options = reasonOptions($context);
    $custom = $selected === null ? ($value !== '' && !in_array($value, $options, true)) : $selected === 'other';
    $selected = $selected ?? ($custom?'other':$value);
    ?>
    <div class="reason-field" data-reason-field>
        <label for="<?= authEscape($id) ?>"><?= authEscape($label) ?></label>
        <select id="<?= authEscape($id) ?>" name="<?= authEscape($name) ?>" <?= $required?'required':'' ?> data-reason-select>
            <option value="">Select a reason</option>
            <?php foreach ($options as $option): ?>
                <option value="<?= authEscape($option) ?>" <?= $selected === $option ? 'selected' : '' ?>><?= authEscape($option) ?></option>
            <?php endforeach; ?>
            <option value="other" <?= $custom ? 'selected' : '' ?>>Other</option>
        </select>
        <div class="reason-other" data-reason-other>
            <label for="<?= authEscape($id) ?>-other">Specify your reason (if Other is selected)</label>
            <textarea id="<?= authEscape($id) ?>-other" name="<?= authEscape($name) ?>_other" maxlength="<?= reasonMaxBytes($context) ?>" rows="3"><?= $custom ? authEscape($value) : '' ?></textarea>
        </div>
    </div>
    <?php
}
