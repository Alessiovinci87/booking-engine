<?php

// Platform emails (03, 6.1). Words and style from docs/guide/glossario.md: guest emails use the
// "Pagina ospite (en)" column; manager emails mirror the Italian panel wording. British English.
return [
    'greeting' => 'Dear guest,',
    'signature' => 'The :property team',
    'confirmed' => [
        'subject' => 'Booking confirmed :code',
        'lines' => ['Booking :code for :unit from :check_in to :check_out is confirmed.', 'Total for the stay: :amount.'],
    ],
    'confirmed_manager' => [
        'subject' => 'New confirmed booking :code',
        'lines' => ['Booking :code by :guest for :unit from :check_in to :check_out is confirmed and paid online.', 'Total for the stay: :amount. The dates also show as booked on the OTAs the next time they read the exported calendars.'],
    ],
    'awaiting_approval' => [
        'subject' => 'Request received :code',
        'lines' => ['We have received request :code for :unit from :check_in to :check_out.', 'The amount is only authorised on your card: it will be charged if the property approves the request.'],
    ],
    'approval_requested' => [
        'subject' => 'New request to approve :code',
        'lines' => ['New request :code for :unit from :check_in to :check_out.', 'Before approving, check the Booking.com and Airbnb calendars.'],
    ],
    'expired' => [
        'subject' => 'Booking not completed :code',
        'lines' => ['The payment for booking :code was not completed in time and the dates have been released.'],
    ],
    'payment_failed' => [
        'subject' => 'Payment failed :code',
        'lines' => ['The payment for booking :code failed and the dates have been released.'],
    ],
    'late_payment' => [
        'subject' => 'Late payment :code',
        'lines' => ['The payment for booking :code arrived after the deadline, when the dates were no longer held.', 'We apologise: the amount will be refunded to you automatically.'],
    ],
    'rejected' => [
        'subject' => 'Request not approved :code',
        'lines' => ['The property could not approve request :code. You have not been charged.'],
    ],
    'approval_expired' => [
        'subject' => 'Request expired :code',
        'lines' => ['Request :code expired without an answer from the property. You have not been charged.'],
    ],
    'approval_expired_manager' => [
        'subject' => 'Request expired without an answer :code',
        'lines' => ['Request :code for :unit from :check_in to :check_out has expired and the dates have been released.'],
    ],
    'capture_failed' => [
        'subject' => 'URGENT: charge failed :code',
        'lines' => ['The charge for booking :code failed. The dates stay held for 24 hours.', 'From the panel, send the guest a payment link or release the dates.'],
    ],
    'recovery_link' => [
        'subject' => 'Complete your payment :code',
        'lines' => ['The payment for booking :code failed. Please complete it from the booking page, using the link below.'],
    ],
    'dates_released' => [
        'subject' => 'Booking not completed :code',
        'lines' => ['The payment for booking :code was not completed and the dates have been released.'],
    ],
    'cancelled' => [
        'subject' => 'Booking cancelled :code',
        'lines' => ['Booking :code has been cancelled.', 'Refund started: :amount. We will write to you again when it is completed.'],
    ],
    'refund_completed' => [
        'subject' => 'Refund completed :code',
        'lines' => ['The refund of :amount for booking :code has been completed.'],
    ],
    'dispute_opened' => [
        'subject' => 'URGENT: payment disputed :code',
        'lines' => ['The guest disputed the payment for booking :code with their bank.', 'Respond to the dispute from your Stripe dashboard before the deadline set by Stripe. The booking status does not change.'],
    ],
    'refund_failed' => [
        'subject' => 'Refund failed :code',
        'lines' => ['The refund of :amount for booking :code failed after three automatic attempts.', 'From the panel you can retry it or mark it as refunded outside the platform (for example by bank transfer).'],
    ],
    'refund_reversed' => [
        'subject' => 'URGENT: refund failed :code',
        'lines' => ['The refund of :amount to :guest for booking :code failed: Stripe reported it after marking it as completed. Please contact the guest.', 'The guest has not received any automatic notice. From the panel you can retry the refund or mark it as refunded outside the platform (for example by bank transfer).'],
    ],
    'capture_failed_reminder' => [
        'subject' => 'Reminder: charge failed :code',
        'lines' => ['The charge for booking :code is still unresolved. The dates will be released in 12 hours.', 'From the panel, send the guest a payment link or release the dates.'],
    ],
    'calendar_conflict_opened' => [
        'subject' => 'Calendar conflict: :unit from :check_in to :check_out',
        'lines' => ['The dates from :check_in to :check_out at :unit (:property) are booked by two different sources.', 'The dates stay blocked and no booking is cancelled automatically. Choose in the panel which booking to keep.'],
    ],
    'calendar_conflict_auto_resolved' => [
        'subject' => 'Calendar conflict resolved: :unit from :check_in to :check_out',
        'lines' => ['The external booking causing the conflict at :unit (:property) from :check_in to :check_out has been removed from the OTA calendar.', 'The conflict was closed automatically. Other bookings on the same dates are unchanged.'],
    ],
    'calendar_sync_unhealthy' => [
        'subject' => 'Imported calendar not synchronised: :source, :unit',
        'lines' => ['For more than 3 hours we have not been able to read the calendar imported from :source for :unit (:property).', 'Dates already imported stay blocked, but new OTA bookings may not appear. Check the calendar address in the panel.'],
    ],
    'quote_sent' => [
        'subject' => 'Your quote for :property',
        'lines' => ['Here is the quote for :unit from :check_in to :check_out: total :amount.', 'The quote is valid until :expires_at (property time, :timezone). You can accept it and pay from the link below.'],
    ],
    // Manager account (6.11): the panel sends these in Italian; English kept aligned for completeness.
    'account' => [
        'greeting' => 'Hello,',
        'signature' => 'The :app team',
    ],
    'account_password_reset' => [
        'subject' => 'Reset your panel password',
        'lines' => ['We have received a request to reset the password of your account.', 'The link below is valid for 60 minutes and can be used only once. After the new password you will still be asked for your two-step verification code.', 'If you did not request a reset, please ignore this email: your current password remains valid.'],
    ],
    'platform_admin_invitation' => [
        'subject' => 'Your access to the :app platform area',
        'lines' => ['You have been made an administrator of the :app platform: from the platform area you activate clients and follow their status, without seeing guest data.', 'Choose your password from the link below. The link is valid for :hours hours and can be used only once.', 'On your first sign-in we will ask you to set up two-step verification with an authenticator app on your phone: the area does not open without it.', 'If you were not expecting this invitation, ignore this email.'],
    ],
    'account_invitation' => [
        'subject' => 'Your access to the :tenant panel',
        'lines' => ['We have created your access to the :tenant panel: from there you manage properties, calendars and direct bookings.', 'Choose your password from the link below. The link is valid for :hours hours and can be used only once.', 'At your first sign-in we will ask you to set up two-step verification with an authenticator app on your phone.', 'If you were not expecting this invitation, ignore this email.'],
    ],
    'account_password_changed' => [
        'subject' => 'Your password has been changed',
        'lines' => ['The password of your panel account was changed on :changed_at (UTC). All other open sessions have been closed.', 'If you did not change it, please reset it right away from the link below and contact support.'],
    ],
    'tenant_export_ready' => [
        'subject' => 'Your data export is ready',
        'lines' => ['The full export of your property data is ready: you will find it on the "Leaving the platform" page of the panel, which asks for your password.', 'It can be downloaded until :expires_at; after that date the file is deleted.'],
    ],
    'offboarding_feed_still_read' => [
        'subject' => 'The exported calendar of :unit is still read by :destination',
        'lines' => [':destination last read the exported calendar of :unit on :last_fetched_at: the link is still active, so we are not switching it off, to avoid leaving dates open by mistake.', 'Remove the calendar from the :destination settings and confirm on the "Leaving the platform" page of the panel.'],
    ],
];
