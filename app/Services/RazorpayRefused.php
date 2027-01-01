<?php

namespace App\Services;

/** Razorpay answered, and the answer was no: nothing happened there. Any other failure leaves that open. */
class RazorpayRefused extends \RuntimeException {}
