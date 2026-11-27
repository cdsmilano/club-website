<?php
/**
 * Privacy & cookie policy (English). DRAFT to be reviewed by the controller's privacy advisor before going live.
 * Placeholders: {venue} {company} {vat} {address} {email} {phone} {site}
 */
return [
    'title' => 'Privacy & Cookie Policy',
    'updated' => 'Last updated: November 2026',
    'sections' => [
        ['h' => 'Data controller', 'p' => [
            'The controller of the data collected through the website {site} is {company}, VAT no. {vat}, with registered office at {address} (hereinafter "{venue}").',
            'For any request concerning your personal data you can write to {email} or call {phone}.',
        ]],
        ['h' => 'What data we process and why', 'ul' => [
            'Contact form: name, email address, phone number (we derive the country from the prefix) and the content of your message, to reply to your request (legal basis: pre-contractual measures and legitimate interest in answering enquiries).',
            'Restaurant booking: first name, last name, email, phone, date, time and number of guests, to manage your booking and the deposit (legal basis: performance of a contract). Payment is handled by Stripe: we never receive or store your card details.',
            'Promotional communications: only if you gave explicit, optional consent (when booking, in the contact form or by joining the mailing list on the site), we use your email to send invitations to events, offers and news. You can withdraw consent at any time using the link in every email.',
            'Club nights, tables and aperitif bookings are made through the Xceed service, which processes your data under its own privacy policy.',
            'Browsing data: IP address and technical information about your device, processed by the server for the operation and security of the site.',
            'Analytics and marketing: only with your consent, data on the use of the site and on bookings collected through Google Tag Manager and connected tools (such as Google Analytics and advertising platforms).',
        ]],
        ['h' => 'Who we share data with', 'p' => [
            'Data is processed by authorised staff and by suppliers acting as data processors: the website hosting provider, the email service, the company that develops and maintains the website and the booking system, Stripe for payments, Mailchimp (Intuit Inc.) to send communications to those who joined the mailing list and, with your consent, Google for analytics and campaigns.',
            'Some suppliers may process data outside the European Economic Area: in such cases the transfer is based on adequacy decisions or on the standard contractual clauses approved by the European Commission.',
            'We do not sell your data and we do not share it with third parties for their own marketing purposes.',
        ]],
        ['h' => 'How long we keep data', 'ul' => [
            'Contact form requests: up to 24 months from the last communication.',
            'Bookings and payments: for the period required by tax and accounting obligations (normally 10 years).',
            'Data used for promotional communications: until consent is withdrawn.',
            'Analytics: according to the retention periods set in the analytics tools, in any case no longer than 14 months.',
        ]],
        ['h' => 'Your rights', 'p' => [
            'At any time you can ask for access to your data, rectification, erasure, restriction of processing and portability, and you can object to processing or withdraw your consent, by writing to {email}.',
            'If you believe the processing does not comply with the law, you can lodge a complaint with the Italian Data Protection Authority (www.garanteprivacy.it).',
        ]],
        ['h' => 'Cookies and similar tools', 'p' => [
            'The site only uses the technical tools needed for it to work (for example to remember your cookie choice). Analytics and marketing cookies are activated only if you give consent through the banner. If you reject them, no tracking cookie is set: Google tools send only anonymous, aggregated signals, with no identifiers and not traceable to you, used to estimate visits and conversions statistically (Consent Mode); the tools of other advertising platforms are not activated.',
            'The booking forms (Stripe for the restaurant, Xceed for the club) may use their own technical cookies, needed to complete the booking and prevent fraud. The map uses OpenStreetMap and does not set cookies.',
            'You can change or withdraw your choice at any time using the "Cookie preferences" button at the bottom of every page.',
        ]],
        ['h' => 'Changes to this policy', 'p' => [
            'This policy may be updated: the current version is always published on this page, with the date of the last update.',
        ]],
    ],
];
