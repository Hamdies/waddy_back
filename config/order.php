<?php

/**
 * Order Configuration
 * 
 * Centralized configuration for order and dispatch settings.
 * These values were previously hardcoded throughout the controllers.
 */

return [
    /*
    |--------------------------------------------------------------------------
    | Delivery Man Settings
    |--------------------------------------------------------------------------
    */
    
    // Rider order requests and assignments go to Android as data-only, so
    // the rider app posts them itself as a looping (insistent) alarm. Turn on
    // only once riders have the app build with the background handler
    // (Waddy Rider 3.3, versionCode 5 or later): older builds show nothing for
    // a data-only push while in the background.
    'rider_alarm_push' => env('RIDER_ALARM_PUSH', false),

    // Store app: ring a closed phone until the new order is opened. Only
    // phones whose build says it can (store_devices.alert_tone) are affected;
    // false sends every phone the plain push.
    'store_alarm_push' => env('STORE_ALARM_PUSH', true),

    // Maximum orders a delivery man can accept at once
    'dm_maximum_orders' => env('DM_MAXIMUM_ORDERS', 10),
    
    // Maximum cash in hand for delivery man (0 = unlimited)
    'dm_max_cash_in_hand' => env('DM_MAX_CASH_IN_HAND', 50000),
    
    // Cash in hand overflow check flag
    'cash_in_hand_overflow_deliveryman' => env('CASH_IN_HAND_OVERFLOW_DM', true),

    // New riders can only be salaried while this is off. Existing freelancers
    // keep their type until it is changed on their record.
    'dm_freelance_enabled' => env('DM_FREELANCE_ENABLED', false),

    // Rider pay plan shown on the Earnings tab: fixed monthly pay, an amount per
    // delivered order, and a bonus each time the month's orders reach another
    // multiple of dm_bonus_orders.
    'dm_fixed_monthly_pay' => env('DM_FIXED_MONTHLY_PAY', 5500),
    'dm_pay_per_order' => env('DM_PAY_PER_ORDER', 15),
    'dm_bonus_orders' => env('DM_BONUS_ORDERS', 100),
    'dm_bonus_amount' => env('DM_BONUS_AMOUNT', 1000),

    /*
    |--------------------------------------------------------------------------
    | Order Scheduling
    |--------------------------------------------------------------------------
    */
    
    // Minutes ahead to show scheduled orders for delivery men
    'schedule_order_lookahead_minutes' => env('ORDER_SCHEDULE_LOOKAHEAD', 30),

    /*
    |--------------------------------------------------------------------------
    | OTP Verification
    |--------------------------------------------------------------------------
    */
    
    // Maximum OTP verification attempts before rate limiting
    'otp_max_attempts' => env('OTP_MAX_ATTEMPTS', 5),
    
    // OTP rate limit decay time in minutes
    'otp_decay_minutes' => env('OTP_DECAY_MINUTES', 15),

    /*
    |--------------------------------------------------------------------------
    | Pagination
    |--------------------------------------------------------------------------
    */
    
    // Default pagination limit for latest orders API
    'latest_orders_default_limit' => env('LATEST_ORDERS_LIMIT', 50),
    
    // Maximum pagination limit
    'latest_orders_max_limit' => env('LATEST_ORDERS_MAX_LIMIT', 100),

    /*
    |--------------------------------------------------------------------------
    | Order Status Transitions
    |--------------------------------------------------------------------------
    | Define valid status transitions for orders
    */
    
    'valid_transitions' => [
        'pending' => ['confirmed', 'accepted', 'canceled'],
        'confirmed' => ['accepted', 'processing', 'canceled'],
        'accepted' => ['processing', 'handover', 'canceled'],
        'processing' => ['handover', 'canceled'],
        'handover' => ['picked_up', 'canceled'],
        'picked_up' => ['out_for_delivery', 'delivered', 'canceled'],
        'out_for_delivery' => ['delivered', 'canceled'],
        'delivered' => ['refund_requested'],
        'refund_requested' => ['refunded'],
        'canceled' => [],
        'refunded' => [],
        'failed' => [],
    ],

    /*
    |--------------------------------------------------------------------------
    | Order Confirmation Model
    |--------------------------------------------------------------------------
    | Who can confirm orders: 'store' or 'deliveryman'
    */
    
    'confirmation_model' => env('ORDER_CONFIRMATION_MODEL', 'store'),

    /*
    |--------------------------------------------------------------------------
    | Cancellation Settings
    |--------------------------------------------------------------------------
    */
    
    'canceled_by_deliveryman' => env('CANCELED_BY_DELIVERYMAN', false),
    'canceled_by_store' => env('CANCELED_BY_STORE', true),
    'canceled_by_customer' => env('CANCELED_BY_CUSTOMER', true),

    /*
    |--------------------------------------------------------------------------
    | Delivery Verification
    |--------------------------------------------------------------------------
    */
    
    'delivery_verification' => env('ORDER_DELIVERY_VERIFICATION', true),
];
