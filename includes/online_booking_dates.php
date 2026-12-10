<?php

// Online reservations begin on the next Philippine calendar day.
function earliestOnlineCheckin(): DateTimeImmutable {
    return new DateTimeImmutable('tomorrow',new DateTimeZone('Asia/Manila'));
}
