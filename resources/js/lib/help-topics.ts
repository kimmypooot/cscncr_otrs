import { activityLog, dashboard } from '@/routes';
import { index as backups } from '@/routes/backups';
import { index as certificateLists } from '@/routes/certificate-lists';
import { edit as signatory } from '@/routes/certificate-signatory';
import { index as agencyRequests } from '@/routes/agency-requests';
import { attendance, evaluations, outputs } from '@/routes/choose';
import { index as collectingOfficers } from '@/routes/collecting-officers';
import { index as collections } from '@/routes/collections';
import { index as documents } from '@/routes/documents';
import { index as visitors } from '@/routes/visitors';
import { index as emailLog } from '@/routes/email-log';
import { index as emailTemplates } from '@/routes/email-templates';
import { index as demand } from '@/routes/demand';
import { index as calendar } from '@/routes/hrd-calendar';
import { manage as allParticipants } from '@/routes/participants';
import { index as mailedReceipts } from '@/routes/mailed-receipts';
import { edit as password } from '@/routes/password';
import { index as programmes } from '@/routes/programmes';
import { index as refunds } from '@/routes/refunds';
import { index as reports } from '@/routes/reports';
import { edit as maintenance } from '@/routes/site-maintenance';
import { index as speakers } from '@/routes/speakers';
import { index as staffPasswords } from '@/routes/staff-passwords';
import { index as supervisory } from '@/routes/supervisory';
import { index as waitlist } from '@/routes/waitlist';

/** The written guides on the Help page. When a screen changes its wording, change it here too. */

export interface Guide {
    title: string;
    steps: string[];
    hrdOnly?: boolean;
}

export interface Topic {
    title: string;
    group: string;
    text: string;
    hrdOnly?: boolean;
    /** The page it is about, when the sidebar has one. */
    href?: string;
    guides: Guide[];
    /** Good to know. */
    notes?: string[];
    /** The same, for HRD only. */
    hrdNotes?: string[];
}

export const topics: Topic[] = [
    {
        title: 'Home',
        group: 'Start here',
        text: 'What needs your attention today, and shortcuts to the usual tasks.',
        href: dashboard().url,
        guides: [
            {
                title: 'Start the day',
                steps: [
                    'Read "Waiting for you". It lists payments to check, withdrawal requests, reminders to send and other unfinished work.',
                    'Select a line to go straight to that work.',
                    'Use the search box to find a person or a training by name.',
                ],
            },
            {
                title: 'Open a training and its participants',
                steps: [
                    'On Home, find "Trainings and registered participants".',
                    'Search for the training, then select its name.',
                    'Use the tabs at the top to move between Participants, Attendance and the others.',
                ],
            },
            {
                title: 'Remind participants the day before',
                steps: [
                    'The day before a training starts, a reminder line appears in "Waiting for you". For a Monday training it also appears on the weekend.',
                    'Select it, then choose Send reminders.',
                    'If more than 50 people are waiting, press it again for the rest. Nobody is reminded twice.',
                ],
            },
        ],
        notes: [
            'Reminders are never sent by themselves. Somebody has to press the button.',
            'A field office sees and works on its own participants only. HRD sees every office.',
        ],
    },
    {
        title: 'Your account',
        group: 'Start here',
        text: 'Password, light or dark screen, and logging out.',
        href: password().url,
        guides: [
            {
                title: 'Change your password',
                steps: [
                    'At the bottom of the sidebar, select My settings.',
                    'Type your current password, then the new one twice.',
                    'Select Change password.',
                ],
            },
            {
                title: 'If you forgot your password',
                steps: [
                    'On the staff login page, select "Forgot your password?".',
                    'Enter your username and registered email.',
                    'Open the link in the email within 30 minutes and set a new password.',
                ],
            },
        ],
        notes: [
            'If your office has no email on file, ask HRD to set a new password.',
            'Log out when you use a shared computer.',
        ],
    },
    {
        title: 'What participants do',
        group: 'Start here',
        text: 'The participant side, so you can guide people who call.',
        guides: [
            {
                title: 'Register for a training',
                steps: [
                    'Choose a training on the public site and log in, or create an account with an email address.',
                    'Type the 6-digit code sent to that email. It works for 10 minutes. With Continue with Google, where it is shown, there is no code or password.',
                    'Fill in the form, tick the agreements, type your full name to sign, and submit it. The training then appears in My Trainings.',
                    'Select Add to calendar to save the dates in Google, Outlook or a phone calendar. The entry does not change if the training is moved.',
                ],
            },
            {
                title: 'Join the waitlist of a full training',
                steps: [
                    'Open the full training, select Join waitlist and log in.',
                    'When a slot opens, it is held for the first person on the list for 24 hours. They are emailed, and My Trainings shows it too.',
                    'Register before the time is up, or give up the slot so the next person gets it.',
                ],
            },
            {
                title: 'Reserve slots for a group',
                steps: [
                    'Log in, open Find a Training, select the training, then Reserve slots for a group.',
                    'Enter the first name, last name and own email address of each person, up to 20.',
                    'Each person is emailed and registers with that email address within 3 days. Nobody is registered until they do it themselves.',
                    'The same page shows who has registered, and can release a slot that is not needed.',
                ],
            },
            {
                title: 'After registering',
                steps: [
                    'Pay the fee, then upload the receipt in My Trainings (PDF, JPG or PNG, up to 3 MB).',
                    'For an online training, select Join online in My Trainings. The button appears once HRD adds the link, for people who are paid, free or on a promissory note.',
                    'Show the QR code from the account at a face to face training. At an online one, scan the code the host shows, log in and select Check in.',
                    'Upload outputs and evaluate the Subject Matter Experts, if the training asks for them.',
                    'Download the certificate from the account.',
                ],
            },
            {
                title: 'Request a training for an agency',
                steps: [
                    'Log in, open Find a Training and select Request a training.',
                    'Enter the training, dates, venue (Online or Face-to-Face) and estimated number of participants, and attach the letter of request.',
                    'When HRD sends the requirements, return the signed form with the agreed dates.',
                    'After the training, send the certificate of actual duties rendered, the signed attendance sheet and the proof of payment.',
                ],
            },
            {
                title: 'Ask for a refund or a mailed receipt',
                steps: [
                    'In My Trainings, find the training. Both need an official receipt number on record.',
                    'For a cancelled registration, select Ask for a refund and enter the amount, the reason and the bank account.',
                    'For a paid registration, select Have your official receipt mailed. Pay the courier fee by GCash, then enter the delivery address and mobile number and attach the proof.',
                    'Follow each step there. An email also arrives each time it moves.',
                ],
            },
        ],
        notes: [
            'People who joined a training before should use the same email address, so their earlier trainings appear.',
            'If someone lost access to their email address, HRD can correct it.',
        ],
    },
    {
        title: 'Manage Trainings',
        group: 'Trainings',
        text: 'Add trainings, choose what the public sees, and keep their status up to date.',
        hrdOnly: true,
        href: programmes().url,
        guides: [
            {
                title: 'Add a training',
                steps: [
                    'Select Add training.',
                    'Fill in the name, dates, mode, venue, slots and fee. Enter 0 if there is no fee.',
                    'If it is online, paste the online link, or add it later with Edit.',
                    'Check the registration deadline. It is one week before the start unless you change it.',
                    'Select Add training. It is saved hidden.',
                    'Back in the list, select Show to put it on the public site.',
                    'For a special event, tick Mark as a Special Event, save, then open its Event Page tab to add the poster, the programme and the Subject Matter Experts.',
                    'To post it on Facebook or Messenger, open the training on the public site and select Share this training. The post shows its name, dates and a CSC NCR picture.',
                ],
            },
            {
                title: 'Hide or delete a training',
                steps: [
                    'Select Hide to take it off the public site. Its registrations are kept.',
                    'Select Delete only for a training nobody registered for. The others cannot be deleted.',
                ],
            },
            {
                title: 'Update the status',
                steps: [
                    'When a yellow notice says trainings should have another status, select Review and update.',
                    'Read the list, then select Update Status.',
                    'To change only one training, select Edit and choose the "Status of the Training".',
                ],
            },
            {
                title: 'Keep the list of names',
                steps: [
                    'Select Training names.',
                    'Add, edit or delete the names offered when adding a training. Existing trainings do not change.',
                ],
            },
        ],
        notes: [
            'The name is locked once people have registered.',
            'Changing the dates of a training does not change the dates on its registrations. Use Reschedule Date for those.',
            '"Allow registration after the deadline" keeps registration open until the start date while slots remain.',
        ],
    },
    {
        title: 'Participants of a training',
        group: 'Trainings',
        text: 'The working list of one training: payments, proofs, withdrawals and emails.',
        guides: [
            {
                title: 'Check a proof of payment',
                steps: [
                    'Open the training and choose the For Verification filter.',
                    'Select Update status on the person, then open the proof of payment.',
                    'If it is correct, choose Paid and enter the OR number, date and collecting officer.',
                    'If it has a problem, choose "Return to participant" and write what is wrong. It is emailed to them.',
                    'Select Save.',
                ],
            },
            {
                title: 'Record one receipt for a group',
                steps: [
                    'Tick the people covered by the receipt, up to 50.',
                    'Select "Record payment for" and the number of people.',
                    'Choose Paid, enter the OR details once, then save.',
                ],
            },
            {
                title: 'Answer a request to withdraw',
                steps: [
                    'Select Update status on the person marked "Asked to withdraw".',
                    'Read the reason.',
                    'Select Approve to cancel the registration and free the slot, or write a remark and select Decline.',
                ],
            },
            {
                title: 'Send an email to participants',
                steps: [
                    'Tick the people, then select "Send an email".',
                    'Choose the acknowledgment letter, the Zoom link, the training advisory or another template.',
                    'Check who will receive it, then select Send. Keep the page open until it finishes.',
                ],
            },
            {
                title: 'Add someone yourself',
                hrdOnly: true,
                steps: [
                    'Use this only for people who cannot register by themselves, such as after the deadline.',
                    'Select Add participant and fill in the form. Check the email address, because whoever owns it can open the registration.',
                    'The person is emailed. If they have no password yet, the email shows how to set one.',
                ],
            },
            {
                title: 'Mark people Completed, transfer or reschedule',
                hrdOnly: true,
                steps: [
                    'For one person, select Mark complete.',
                    'For many, tick them and select Update Training Status.',
                    'To move people to another schedule, use Transfer Training. Their slots move with them.',
                    'To change only the dates on their registrations, use Reschedule Date.',
                ],
            },
        ],
        notes: [
            'The Zoom link goes only to people who are Paid or on a Promissory Note. The advisory, which asks for payment, goes only to those still Pending.',
            'On a free training everyone holding a slot is marked Free. There is no payment to record, and the Zoom link goes to all of them.',
            'A promissory note keeps the slot, but the certificate waits for the payment.',
            'After a payment or status change, a message offers Undo for about half a minute.',
            "History shows every change to a person's payment.",
            'Export to Excel, Print attendance sheet and the food restrictions for catering are on the same page.',
        ],
        hrdNotes: [
            'The By Field Office tab shows which office to follow up for payments.',
        ],
    },
    {
        title: 'All Participants',
        group: 'Trainings',
        text: 'Everyone who has registered for any training.',
        hrdOnly: true,
        href: allParticipants().url,
        guides: [
            {
                title: "Correct a person's details",
                steps: [
                    'Find the person by name, email, agency, OR number or training.',
                    'Select Edit, correct the details, then save. It applies to all their trainings.',
                ],
            },
            {
                title: 'See or change one of their trainings',
                steps: [
                    'Select Details to see every training they registered for.',
                    'Use the pencil to change that training only, or the bin to delete that registration.',
                ],
            },
            {
                title: 'Add a participant',
                steps: [
                    'Select "Add a participant" and choose the training.',
                    'Fill in the form and save. The person is emailed how to see the registration.',
                ],
            },
        ],
        notes: [
            'On finished trainings, Edit changes only the name, email and contact number. The position and agency stay as they were at that time.',
            'If a yellow notice says several email addresses were used, check first whether they are different people.',
        ],
    },
    {
        title: 'Attendance',
        group: 'Trainings',
        text: 'Scan QR codes at the door, show a check-in QR online, or mark attendance by hand.',
        href: attendance().url,
        guides: [
            {
                title: 'Set up a scanner',
                steps: [
                    'Open Attendance scanner and choose the training.',
                    'Give the scanner a name if you want, then select Create link.',
                    'Select "Copy link and code" and give both to the helper. They are shown only once.',
                    'The helper opens the link with internet and types the 6-digit code.',
                    'After that, scanning works without internet. The scans are sent when the internet is back.',
                ],
            },
            {
                title: 'Take attendance online',
                hrdOnly: true,
                steps: [
                    'On a training day, open the training and select Show check-in QR. It is there for online and hybrid trainings.',
                    'Share that page in Zoom, at a time you did not announce.',
                    'Select "Copy link for the chat" and paste it in the chat, for people who joined on their phone.',
                    'Participants scan the code, log in and select Check in. They are marked Present with the time.',
                    'Afterwards, open the Attendance tab and use "Not checked in today" to review who is missing.',
                ],
            },
            {
                title: 'Mark attendance by hand',
                steps: [
                    'Open the Attendance tab of the training and choose the day.',
                    'Select Present, Late, Absent or Excused beside each name.',
                    'For an online or hybrid training, turn on "Camera on" for each person who opened their camera that day. For many, tick them and select Camera on at the bottom.',
                    'Use "Not checked in today" to see who is missing.',
                ],
            },
            {
                title: 'Practice first',
                steps: [
                    'Tick "For practice" when creating the link.',
                    'Try scanning on any day. Nothing is recorded.',
                ],
            },
        ],
        notes: [
            'Scanners are for face to face and hybrid trainings.',
            'The online check-in QR changes every 5 minutes. People whose payment is still Pending cannot check in, except at a free training.',
            'The helper must not clear the browser data while scans are still waiting on the phone.',
            'If a link is lost or shared by mistake, select Turn off and create a new one.',
            'You can also scan a QR code with a phone camera while logged in as staff, then confirm.',
        ],
    },
    {
        title: 'Participant outputs',
        group: 'Trainings',
        text: 'The work participants submit for each day of a training.',
        href: outputs().url,
        guides: [
            {
                title: 'Turn collecting on',
                hrdOnly: true,
                steps: [
                    'Open Participant outputs and choose the training.',
                    'Select Collect outputs. Participants can now upload one file for each day.',
                    'Select Stop collecting to end it. Files already sent are kept.',
                ],
            },
            {
                title: 'Check the outputs',
                steps: [
                    'Open the training\'s outputs and select "To review".',
                    "Select a file's status and open the file.",
                    'Select Approve, or write a remark and select Return. The remark is emailed.',
                ],
            },
        ],
        notes: [
            'A field office sees a training here only after HRD turns collecting on.',
        ],
    },
    {
        title: 'SME Evaluations',
        group: 'Trainings',
        text: 'Participants rate the session and the Subject Matter Experts from 1 to 5 using a QR code for each day.',
        hrdOnly: true,
        href: evaluations().url,
        guides: [
            {
                title: 'Prepare the evaluation',
                steps: [
                    'Open SME Evaluations and choose the training.',
                    'Add each Subject Matter Expert, the topic if any, and tick the days they speak.',
                    'Select Save Subject Matter Experts.',
                    'Select "Show or print the QR codes" and display the code on its day.',
                ],
            },
            {
                title: 'Read the results',
                steps: [
                    "Open the training's Evaluations tab.",
                    'See how many have answered, the averages and the comments. Names are not shown.',
                ],
            },
        ],
        notes: [
            'Someone who speaks on days in a row is evaluated once, on the last of those days.',
            'An evaluation opens on its day and stays open.',
            'Each one also covers design, materials, administration and application. All ratings and comments are required.',
            'A missing evaluation is only a warning. Certificates can still be issued.',
        ],
    },
    {
        title: 'Subject Matter Experts',
        group: 'Trainings',
        text: 'The list of Subject Matter Experts and their ratings across trainings.',
        hrdOnly: true,
        href: speakers().url,
        guides: [
            {
                title: 'Add or update a Subject Matter Expert',
                steps: [
                    'Select Add Subject Matter Expert, or Edit beside a name.',
                    'Enter the name, position and office, then save.',
                    'Untick Active to stop offering the Subject Matter Expert for new trainings. Past ratings are kept.',
                ],
            },
        ],
        notes: [
            "Select a Subject Matter Expert's name to see the ratings per training.",
        ],
    },
    {
        title: 'Supervisory courses',
        group: 'Trainings',
        text: 'Which courses are supervisory, and who has attended them.',
        hrdOnly: true,
        href: supervisory().url,
        guides: [
            {
                title: 'Choose the courses',
                steps: [
                    'Select "Choose the courses".',
                    'Tick each supervisory course. Every run with that name counts, past and future.',
                ],
            },
            {
                title: 'Check a supporting document',
                steps: [
                    "Open the training's Participants tab.",
                    'Open "Supervisory document" under the person\'s status.',
                    'Select Mark verified if it is correct.',
                ],
            },
        ],
        notes: [
            'The page shows the salary grade rule used at registration.',
            'A training added later under a different name has to be ticked too.',
        ],
    },
    {
        title: 'Training requests',
        group: 'Trainings',
        text: 'Agencies asking CSC NCR to hold a training for their own people. The number beside the link is how many wait for you.',
        hrdOnly: true,
        href: agencyRequests().url,
        guides: [
            {
                title: 'Answer a request',
                steps: [
                    'Open the letter of request, then select Take this request and enter who will handle it.',
                    "When you tell the Regional Director's office, select Regional Director's office told. OTRS does not email them.",
                    'Select Send the requirements. Attach the response letter and, if needed, the form to sign.',
                    'The request moves to Waiting for the agency until they return the signed form.',
                ],
            },
            {
                title: 'After the agency confirms',
                steps: [
                    'Add the training in Manage Trainings with the agreed dates and venue.',
                    'Come back and select Mark training as added.',
                    'After the training, the agency sends the documents. The request returns to Waiting for HRD when all are in.',
                    'Check the payment and documents, then select Check and complete.',
                ],
            },
        ],
        notes: [
            'You can decline at any step before Completed. The agency is emailed the reason.',
            'The agency can cancel until it returns the signed form.',
            'If a document is wrong, contact the agency. They can send it again until you complete the request.',
        ],
    },
    {
        title: 'Calendar',
        group: 'Trainings',
        text: 'Trainings and HRD activities by month. Only HRD sees it.',
        hrdOnly: true,
        href: calendar().url,
        guides: [
            {
                title: 'Add an activity',
                steps: [
                    'Select a day, or Add activity.',
                    'Enter the title, dates and type. Choose a recurrence if it repeats.',
                    'Select Save.',
                ],
            },
        ],
        notes: [
            'Trainings appear by themselves.',
            'For a repeating activity, "Delete this and later" also removes the ones after it.',
        ],
    },
    {
        title: 'Certificates of a training',
        group: 'Certificates',
        text: 'Certificates of people who completed a training.',
        guides: [
            {
                title: 'Issue certificates',
                hrdOnly: true,
                steps: [
                    'Mark the participants Completed first.',
                    'Open Issue certificates and choose the training.',
                    'Choose the format, then check the venue, training hours and level.',
                    'Select "Issue to everyone without one", or Issue beside one name.',
                    'Open a few of them to check the details.',
                    'Tick the certificates, then select Email or Download ZIP. Email sends up to 50 at a time.',
                ],
            },
            {
                title: 'Correct a certificate',
                hrdOnly: true,
                steps: [
                    "Correct the participant's details first.",
                    'Tick the certificate and select Regenerate. The number and QR code stay the same.',
                ],
            },
            {
                title: 'View certificates',
                steps: [
                    'Open the training and select the Certificates tab.',
                    'Select a certificate number to open the PDF.',
                ],
            },
        ],
        notes: [
            'A certificate is on hold until the person is Paid, except a Certificate of Appearance or a free training.',
            'A promissory note does not count as payment.',
            'Missing outputs are shown as a reminder. They do not stop a certificate.',
        ],
        hrdNotes: [
            'Issue certificates in the sidebar lists the trainings to choose from.',
        ],
    },
    {
        title: 'Certificates for non-registrants',
        group: 'Certificates',
        text: 'For people who are not registered in OTRS.',
        hrdOnly: true,
        href: certificateLists().url,
        guides: [
            {
                title: 'Issue to non-registrants',
                steps: [
                    'Check payment and attendance yourself. OTRS has no record of these people.',
                    'Enter the training, dates, mode, venue, format and hours.',
                    'Paste the names, positions and agencies from Excel, up to 200 people.',
                    'Select "Check and issue", read the summary, then select Issue Certificates.',
                    'Open the list, tick the certificates and select Download ZIP.',
                ],
            },
        ],
        notes: [
            'These can be downloaded but not emailed.',
            'They can be corrected later, but not withdrawn.',
        ],
    },
    {
        title: 'Signatories',
        group: 'Certificates',
        text: 'Who signs the certificates: their names, titles and signatures.',
        hrdOnly: true,
        href: signatory().url,
        guides: [
            {
                title: 'Change a signatory',
                steps: [
                    'Find the card of the person who signs that format.',
                    'Enter the name and title.',
                    'Upload the signature as a PNG with a transparent background, up to 1 MB.',
                    'Check the preview, then select Save.',
                ],
            },
        ],
        notes: [
            'The signature is printed on certificates of online trainings only. The others are signed by hand.',
            'Certificates already issued do not change.',
        ],
    },
    {
        title: 'Sent emails',
        group: 'Emails',
        text: 'Every email OTRS sent, and whether it was accepted.',
        href: emailLog().url,
        guides: [
            {
                title: 'Find out if an email was sent',
                steps: [
                    'Search by name, email address or subject.',
                    'Choose Failed under Show to see only the emails that did not go out.',
                ],
            },
        ],
        notes: [
            '"Sent" means the mail server accepted it. It can still be returned if the address is wrong, so check the spelling and ask the person to look in spam.',
        ],
    },
    {
        title: 'Email templates',
        group: 'Emails',
        text: 'The wording of the emails staff send from a participant list.',
        hrdOnly: true,
        href: emailTemplates().url,
        guides: [
            {
                title: 'Change or add a template',
                steps: [
                    'Select Edit beside a template, or Add template.',
                    'Write the subject and message, then save. Every office uses the new wording.',
                    'Select Restore to bring back the original wording of a built-in template.',
                ],
            },
        ],
    },
    {
        title: 'Documents',
        group: 'Records and reports',
        text: 'Office orders and memos, each with a number and a QR code anyone can verify.',
        hrdOnly: true,
        href: documents().url,
        guides: [
            {
                title: 'Issue a document',
                steps: [
                    'Select New document and fill in the type, date, recipient and subject.',
                    'Leave the sequence number blank to use the next one.',
                    'Save it as Active, or as Draft if it is not final.',
                    'Copy the verification link. It is shown only once.',
                    'Download the QR code and print it on the document.',
                ],
            },
            {
                title: 'Review an entry from a division',
                steps: [
                    'Open the Draft tab and choose the entry marked "External submission".',
                    'Check it and select Edit if something is wrong.',
                    'Select Activate. Only then can its QR code be verified.',
                ],
            },
            {
                title: 'Archive or revoke',
                steps: [
                    'Open the document.',
                    'Select Archive to put it away, or Revoke and write the reason if it is no longer valid.',
                    'Select "Restore to Active" to bring it back.',
                ],
            },
        ],
        notes: [
            'Replacing a QR code stops every printed copy of the old one from working.',
            'Divisions submit through the public document submission page, using the access code from HRD.',
            'The type and date cannot be changed after saving.',
        ],
    },
    {
        title: 'Waitlist and Groups',
        group: 'Trainings',
        text: 'People waiting for a slot in a full training, and slots reserved for a group.',
        hrdOnly: true,
        href: waitlist().url,
        guides: [
            {
                title: 'Give waiting people a slot',
                steps: [
                    'Open the training in Manage Trainings and raise its slots, or wait for somebody to withdraw.',
                    'Free slots are offered in the order people joined. Each is held for 24 hours and the person is emailed.',
                    'If they do not register in time, the slot goes to the next person.',
                ],
            },
            {
                title: 'Remove somebody',
                steps: [
                    'Select Remove beside the name and confirm. A slot held for them goes to the next person.',
                ],
            },
        ],
        notes: [
            'While people are waiting, visitors see the training as full, even when a slot is free.',
            'Slots reserved for a group are held for 3 days, but not past the registration deadline. Unused ones are released.',
            'No slot is offered after registration closes.',
            'There is no timer on the server. The list moves when somebody opens the site, at most once a minute.',
        ],
    },
    {
        title: 'Reports',
        group: 'Records and reports',
        text: 'Trainings, people trained and revenue for a month, quarter or year.',
        hrdOnly: true,
        href: reports().url,
        guides: [
            {
                title: 'Make a report',
                steps: [
                    'Choose Month, Quarter or Year, then the period.',
                    'Select Export to Excel or Print.',
                ],
            },
        ],
        notes: [
            'A report covers trainings that started in the period.',
            'Only people marked Completed count as trained.',
        ],
    },
    {
        title: 'Demand Report',
        group: 'Records and reports',
        text: 'Which trainings people want, to help plan the next schedule.',
        hrdOnly: true,
        href: demand().url,
        guides: [
            {
                title: 'See what to offer again',
                steps: [
                    'Choose the year.',
                    'Look at the trainings marked High demand. Somebody waited and did not get a slot, or at least 90% of the slots were filled.',
                    'See Trainings agencies asked for, at the bottom, for what agencies requested.',
                    'Select Export to Excel or Print.',
                ],
            },
        ],
        notes: [
            'Waitlist figures start from the day the waitlist was added. Earlier trainings show 0.',
            'Filled is only as right as the slots entered in Manage Trainings.',
        ],
    },
    {
        title: 'Collections',
        group: 'Records and reports',
        text: 'Fees collected and not yet collected for each training.',
        hrdOnly: true,
        href: collections().url,
        guides: [
            {
                title: 'Print the collections',
                steps: [
                    'Choose the month and year.',
                    'Select Print or Export to Excel.',
                ],
            },
        ],
        notes: [
            'Amounts are the fee times the number of people, not the amounts written on receipts.',
            'The PRIME-HRM discount counts as 80% of the fee. Promissory notes are in neither total.',
        ],
    },
    {
        title: 'Refunds',
        group: 'Records and reports',
        text: 'Fees to return to people whose paid registration was cancelled. The number beside the link is how many you have not reviewed.',
        hrdOnly: true,
        href: refunds().url,
        guides: [
            {
                title: 'Process a refund',
                steps: [
                    'Check the amount against the official receipt, then select Move to Processing and correct the amount if needed.',
                    'Move it to Forwarded to MSD, For Release and Refunded as each is done.',
                    'If it cannot be refunded, select Decline and give the reason.',
                ],
            },
        ],
        notes: [
            'The participant is emailed at every step, with your remark.',
            'A step cannot be undone, and the amount is fixed after the first one.',
            'Keep the receipt number when you cancel a paid person. Without it they cannot ask for a refund.',
        ],
    },
    {
        title: 'Visitors',
        group: 'Records and reports',
        text: 'How many people visited the public site, by day and by month.',
        hrdOnly: true,
        href: visitors().url,
        guides: [
            {
                title: 'See the visitor count',
                steps: [
                    'Open Visitors to see today, this month and the total.',
                    'The table lists the last 30 days.',
                ],
            },
        ],
        notes: [
            'Each browser is counted once a day. Signed-in staff are not counted.',
        ],
    },
    {
        title: 'Mailed receipts',
        group: 'Records and reports',
        text: 'Official receipts to send by courier, when courier delivery is on in Site settings. The number beside the link is how many payments you have not checked.',
        hrdOnly: true,
        href: mailedReceipts().url,
        guides: [
            {
                title: 'Start taking requests',
                steps: [
                    'Select Courier fee settings.',
                    'Enter the GCash number, account name and courier fee, then save. Participants can ask from then on.',
                    'To stop taking new requests, empty the three boxes and save.',
                ],
            },
            {
                title: 'Send a receipt',
                steps: [
                    'Select View proof and check that the courier fee arrived in the GCash account, then select Move to Payment Verified.',
                    'Move it to Preparing and Ready for Shipment as each is done.',
                    'When you hand it to the courier, select Move to Shipped and enter the courier and tracking number.',
                    'Move it to Delivered once it arrives.',
                    'If it cannot be mailed, select Decline and give the reason.',
                ],
            },
        ],
        notes: [
            'The participant is emailed at every step and sees the tracking number in My Trainings.',
            'Participants can cancel only until you confirm the courier fee.',
            'A step cannot be undone, and the tracking number cannot be changed later.',
        ],
    },
    {
        title: 'Collecting officers',
        group: 'Records and reports',
        text: 'Staff allowed to receive payments. You choose one when recording a payment.',
        hrdOnly: true,
        href: collectingOfficers().url,
        guides: [
            {
                title: 'Add an officer',
                steps: [
                    'Select Add officer.',
                    'Enter the name, position and field office, then save.',
                ],
            },
        ],
        notes: [
            'An officer named on a receipt is locked and cannot be deleted.',
        ],
    },
    {
        title: 'Office passwords',
        group: 'System',
        text: 'For a field office that is locked out.',
        hrdOnly: true,
        href: staffPasswords().url,
        guides: [
            {
                title: 'Set a new password',
                steps: [
                    'Find the office and select Set password.',
                    'Type the new password twice and save. The office is logged out everywhere.',
                    'Give the password to the office yourself. Nothing is emailed.',
                ],
            },
        ],
    },
    {
        title: 'Activity log',
        group: 'System',
        text: 'Who changed what, and when.',
        hrdOnly: true,
        href: activityLog().url,
        guides: [
            {
                title: 'Trace a change',
                steps: [
                    'Search by name, user or record number.',
                    'Narrow it by action, user or dates.',
                    'Read what the record held before and after.',
                ],
            },
        ],
    },
    {
        title: 'Backup',
        group: 'System',
        text: 'A copy of all records in the database.',
        hrdOnly: true,
        href: backups().url,
        guides: [
            {
                title: 'Back up',
                steps: [
                    'Select Back up now. Do this every week and before any big change.',
                    'Select Download and keep the file somewhere safe. It holds personal information.',
                ],
            },
        ],
        notes: [
            'The newest 10 backups are kept. Older ones are removed automatically.',
            'Uploaded files, certificates and QR images are not included.',
            'Putting a backup back is done on the server by the system administrator.',
        ],
    },
    {
        title: 'Site settings',
        group: 'System',
        text: 'Turn courier delivery on or off, and close the public site while you work on it.',
        hrdOnly: true,
        href: maintenance().url,
        guides: [
            {
                title: 'Turn courier delivery of receipts on or off',
                steps: [
                    'Under Courier delivery of official receipts, use the switch.',
                    'When turning it on, enter the courier fee settings on the Mailed receipts page.',
                ],
            },
            {
                title: 'Close and reopen the site',
                steps: [
                    'Write the message visitors will see and select Save message.',
                    'Select Close site and confirm. Nobody can register while it is closed.',
                    'Select Reopen site when you are done.',
                ],
            },
        ],
        notes: [
            'Staff can still log in, and documents can still be verified, while the site is closed.',
        ],
    },
];
