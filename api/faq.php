<?php
declare(strict_types=1);

require_once __DIR__ . '/config.php';

jsonResponse([
    'success' => true,
    'faqs' => [
        [
            'id' => 1,
            'question' => 'What are your rental policies?',
            'answer' => 'We allow rentals for a minimum of 1 day. The return date must be strictly after the delivery date, and past dates cannot be selected for booking.',
        ],
        [
            'id' => 2,
            'question' => 'What is your damage policy?',
            'answer' => 'Every hardware unit has a unique serial number that is tracked. If the unit is returned damaged, a fine is calculated based on condition. Major damages may result in replacement cost charges.',
        ],
        [
            'id' => 3,
            'question' => 'What are the delivery expectations?',
            'answer' => 'Once your order is Confirmed, our team dispatches the item to your delivery address and city. You can track live status updates in the My Bookings tab.',
        ],
        [
            'id' => 4,
            'question' => 'Can I cancel my order?',
            'answer' => 'Yes, you can cancel your order directly from My Bookings as long as its status is Pending or Confirmed before shipping.',
        ],
        [
            'id' => 5,
            'question' => 'How does OTP login verification work?',
            'answer' => 'For customer account security, ONYXPLAY uses 2FA email OTP verification. Each 6-digit code is valid for 5 minutes with a 30-second resend cooldown.',
        ],
        [
            'id' => 6,
            'question' => 'Which payment methods are supported?',
            'answer' => 'We support Razorpay (UPI, GPay, PhonePe, Debit/Credit Cards, Netbanking) as well as sandbox testing mode during local development.',
        ],
    ],
]);
