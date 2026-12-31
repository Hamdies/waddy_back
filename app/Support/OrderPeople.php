<?php

namespace App\Support;

use Illuminate\Database\Eloquent\Model;

/**
 * What a store's phone gets to know about the people of an order. Whole rows
 * used to be sent: the customer's balance, push token and login token, the
 * rider's ID number, ID photo and push token. These are lists of what is
 * allowed, so a new column stays private until added here.
 */
class OrderPeople
{
    /** Everything any version of the store app reads. */
    public const CUSTOMER = ['id', 'f_name', 'l_name', 'phone', 'email', 'image_full_url', 'created_at', 'updated_at'];
    public const RIDER = ['id', 'f_name', 'l_name', 'phone', 'email', 'image_full_url', 'zone_id', 'active', 'application_status'];

    /** @param iterable<\App\Models\Order> $orders */
    public static function trim(iterable $orders, array $customer = self::CUSTOMER): void
    {
        foreach ($orders as $order) {
            self::customer($order->customer, $customer);
            if ($order->relationLoaded('delivery_man')) {
                $order->delivery_man?->setVisible(self::RIDER);
            }
        }
    }

    public static function customer(?Model $customer, array $fields = self::CUSTOMER): void
    {
        if (!$customer) {
            return;
        }
        if ($customer->hide_phone) {
            $customer->phone = null;
        }
        $customer->setVisible($fields);
    }
}
