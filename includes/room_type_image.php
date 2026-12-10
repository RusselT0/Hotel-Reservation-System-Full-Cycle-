<?php

function roomTypeImagePath(?string $path): string {
    return $path && preg_match('~\Aassets/images/(?:room_types/[a-f0-9]{32}\.(?:jpg|png|webp)|standard room\.jfif|family room\.webp|event hall\.jfif)\z~', $path) && is_file(__DIR__.'/../'.$path)
        ? $path : 'assets/images/hero.webp';
}

function storeRoomTypeImage(array $file): ?string {
    if (($file['error'] ?? UPLOAD_ERR_NO_FILE) === UPLOAD_ERR_NO_FILE) return null;
    if ($file['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($file['tmp_name']) || $file['size'] < 1 || $file['size'] > 2*1024*1024) {
        throw new RuntimeException('Choose an image no larger than 2 MB.');
    }
    $types = ['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($file['tmp_name']);
    $info = @getimagesize($file['tmp_name']);
    if (!isset($types[$mime]) || !$info || $info['mime'] !== $mime || $info[0] > 6000 || $info[1] > 6000 || $info[0] < 1 || $info[1] < 1) {
        throw new RuntimeException('Choose a valid JPG, PNG or WebP image up to 6000 pixels per side.');
    }
    $path = 'assets/images/room_types/'.bin2hex(random_bytes(16)).'.'.$types[$mime];
    if (!move_uploaded_file($file['tmp_name'], __DIR__.'/../'.$path)) throw new RuntimeException('Unable to store the room image.');
    return $path;
}
