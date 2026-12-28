@extends('layouts.legal')

@section('title', 'Privacy Policy')
@section('heading', 'Privacy Policy')
@section('lead', 'How Parrot Support handles information for Parrot Canada staff.')
@section('description', 'Privacy Policy for the Parrot Support staff app and WhatsApp inbox.')

@section('content')
    <p>Last updated: 28 December 2026</p>
    <p>
        This Privacy Policy describes how <strong>Parrot Canada Visa Consultant</strong>
        (“Parrot Canada”, “we”) handles information in the <strong>Parrot Support</strong>
        staff application and the related web inbox at
        <a href="https://whatsapp.parrotcanada.site">whatsapp.parrotcanada.site</a>.
        The app is for authorized staff only. It is not a consumer WhatsApp client.
    </p>

    <h2>Who can use the app</h2>
    <p>
        Staff sign in with their organization account. Customers do not create accounts
        in this app. Customer messages arrive through the WhatsApp Business platform
        connected to our support number.
    </p>

    <h2>Information we process</h2>
    <ul>
        <li><strong>Staff account data:</strong> name, email or username, role, and sign-in activity needed to operate the inbox.</li>
        <li><strong>Customer conversation data:</strong> WhatsApp phone number, profile name when WhatsApp provides it, message text, delivery status, and attachments such as photos, documents, or voice notes that a customer or staff member sends in a support chat.</li>
        <li><strong>Device data for notifications:</strong> a push-notification token so the staff device can receive new-message alerts.</li>
        <li><strong>On-device permissions:</strong> contacts, camera, photo library, and microphone are used only when a staff member chooses those features (pick a number, attach a photo, record a voice message). We do not sell this data and we do not use it for advertising.</li>
    </ul>

    <h2>How we use information</h2>
    <ul>
        <li>To let authorized staff read and reply to customer WhatsApp conversations.</li>
        <li>To assign or transfer chats, send follow-up templates, and keep an operational record of support work.</li>
        <li>To send staff push notifications about new messages.</li>
        <li>To secure the service, prevent abuse, and meet legal obligations.</li>
    </ul>

    <h2>Sharing</h2>
    <p>We share information only as needed to run the service:</p>
    <ul>
        <li><strong>Meta / WhatsApp</strong> to send and receive Business messages.</li>
        <li><strong>Apple Push Notification service and Firebase Cloud Messaging</strong> to deliver staff notifications.</li>
        <li><strong>Hosting providers</strong> that store the inbox on our behalf.</li>
    </ul>
    <p>We do not sell personal information. We do not use conversation content for third-party advertising or tracking across other companies’ apps or websites.</p>

    <h2>Retention</h2>
    <p>
        Conversation records are kept for as long as needed to provide customer support,
        resolve disputes, and meet operational or legal requirements. Staff can ask an
        administrator to correct or delete account information that is no longer required.
    </p>

    <h2>Security</h2>
    <p>
        Access is limited to signed-in staff. Chats may be restricted to assigned staff.
        Traffic to the service uses HTTPS. No method of transmission or storage is
        completely secure, and we work to protect information with reasonable technical
        and organizational measures.
    </p>

    <h2>Your choices</h2>
    <p>
        Staff can deny camera, microphone, contacts, or photo permissions in iOS Settings;
        related features will not work until permission is granted. Customers who want
        their WhatsApp conversation data corrected or deleted can contact us using the
        details below.
    </p>

    <h2>Children</h2>
    <p>Parrot Support is a workplace tool and is not directed at children.</p>

    <h2>Contact</h2>
    <p>
        Parrot Canada Visa Consultant<br>
        Email: <a href="mailto:infos@visaconsultantcanada.com">infos@visaconsultantcanada.com</a><br>
        Web: <a href="https://www.visaconsultantcanada.com">www.visaconsultantcanada.com</a>
    </p>
@endsection
