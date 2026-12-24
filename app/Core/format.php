<?php

// Định dạng tiền khi hiển thị. Không dùng chuỗi hiển thị để lưu vào MySQL.
function formatVnd(?string $amount): string
{
    [$whole, $fraction] = array_pad(explode('.', $amount ?: '0', 2), 2, '');
    $grouped = preg_replace('/\B(?=(?:[0-9]{3})+(?![0-9]))/', '.', $whole);
    return $grouped . (trim($fraction, '0') === '' ? '' : ',' . str_pad($fraction, 2, '0')) . ' ₫';
}
