<?php

declare(strict_types=1);

namespace CampusFrancePay\Payment;

/**
 * Sélectionne la passerelle selon PAYMENT_MODE (local ou fedapay).
 */
final class GatewayFactory
{
    public static function make(): PaymentGateway
    {
        if (mode_local()) {
            return new LocalGateway();
        }

        return new FedaPayGateway();
    }
}
