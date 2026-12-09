<?php

namespace App\Enums;

enum Permission: string
{
    // Admin panel
    case AccessAdminPanel = 'access admin panel';
    case ManageArtists = 'manage artists';
    case ReviewArtworks = 'review artworks';
    case ManageCatalog = 'manage catalog';
    case ManageOrders = 'manage orders';
    case VerifyPayments = 'verify payments';
    case ManagePayouts = 'manage payouts';
    case ManageCoupons = 'manage coupons';
    case ModerateReviews = 'moderate reviews';
    case HandleCopyrightReports = 'handle copyright reports';
    case ManageContent = 'manage content';
    case ManageUsers = 'manage users';
    case ManageSettings = 'manage settings';
    case ViewReports = 'view reports';
    case ViewActivityLog = 'view activity log';
    case ModerateMessages = 'moderate messages';

    // Artist panel
    case ManageOwnArtworks = 'manage own artworks';
    case FulfilOwnOrders = 'fulfil own orders';
    case RequestPayouts = 'request payouts';

    /**
     * Permissions each role gets. Admin gets every permission.
     *
     * @return array<string, list<self>>
     */
    public static function forRoles(): array
    {
        return [
            Role::Admin->value => self::cases(),
            Role::Moderator->value => [
                self::AccessAdminPanel,
                self::ReviewArtworks,
                self::ModerateReviews,
                self::HandleCopyrightReports,
                self::ManageContent,
                self::ModerateMessages,
            ],
            Role::Artist->value => [
                self::ManageOwnArtworks,
                self::FulfilOwnOrders,
                self::RequestPayouts,
            ],
            Role::Customer->value => [],
        ];
    }
}
