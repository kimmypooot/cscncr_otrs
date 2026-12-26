/** The flowcharts on the Help page. Steps are numbered in the order they are listed here. */

export interface FlowStep {
    id: string;
    /** Position in `lanes`, from the left. */
    lane: number;
    row: number;
    text: string;
    kind?: 'start' | 'decision' | 'end';
}

export interface Flow {
    id: string;
    title: string;
    text: string;
    hrdOnly?: boolean;
    lanes: string[];
    steps: FlowStep[];
    links: [from: string, to: string, label?: string][];
}

/** Most steps simply lead to the next one listed. */
const inOrder = (...ids: string[]): Flow['links'] =>
    ids.slice(1).map((id, i) => [ids[i], id]);

export const flows: Flow[] = [
    {
        id: 'whole',
        title: 'The whole process',
        text: 'One training, from adding it to giving the certificates. HRD can also do every step of the field office. A free training skips the payment steps.',
        lanes: ['Participant', 'Field office', 'HRD', 'OTRS'],
        steps: [
            {
                id: 'add',
                lane: 2,
                row: 0,
                kind: 'start',
                text: 'Add the training. It is saved hidden',
            },
            { id: 'show', lane: 2, row: 1, text: 'Show it to the public' },
            { id: 'register', lane: 0, row: 2, text: 'Log in and register' },
            {
                id: 'hold',
                lane: 3,
                row: 3,
                text: 'Hold a slot and mark the payment Pending',
            },
            {
                id: 'pay',
                lane: 0,
                row: 4,
                text: 'Pay the fee and upload the receipt',
            },
            {
                id: 'check',
                lane: 1,
                row: 5,
                kind: 'decision',
                text: 'Is the receipt correct?',
            },
            { id: 'paid', lane: 1, row: 6, text: 'Record the payment as Paid' },
            { id: 'mail', lane: 3, row: 7, text: 'Email the participant' },
            {
                id: 'advise',
                lane: 1,
                row: 8,
                text: 'Send the Zoom link if online, then the reminder',
            },
            { id: 'attend', lane: 0, row: 9, text: 'Attend the training' },
            { id: 'mark', lane: 1, row: 10, text: 'Record the attendance' },
            {
                id: 'outputs',
                lane: 0,
                row: 11,
                text: 'Upload outputs and evaluate the speakers, if asked',
            },
            {
                id: 'complete',
                lane: 2,
                row: 12,
                text: 'Mark the participants Completed',
            },
            { id: 'issue', lane: 2, row: 13, text: 'Issue the certificates' },
            {
                id: 'get',
                lane: 0,
                row: 14,
                kind: 'end',
                text: 'View or download the certificate',
            },
        ],
        links: [
            ...inOrder('add', 'show', 'register', 'hold', 'pay', 'check'),
            ['check', 'pay', 'No'],
            ['check', 'paid', 'Yes'],
            ...inOrder(
                'paid',
                'mail',
                'advise',
                'attend',
                'mark',
                'outputs',
                'complete',
                'issue',
                'get',
            ),
        ],
    },
    {
        id: 'payment',
        title: 'Checking a payment',
        text: 'What happens after a participant sends a receipt.',
        lanes: ['Participant', 'Field office or HRD', 'OTRS'],
        steps: [
            {
                id: 'send',
                lane: 0,
                row: 0,
                kind: 'start',
                text: 'Upload the receipt in My Trainings',
            },
            {
                id: 'flag',
                lane: 2,
                row: 1,
                text: 'Show the person as For Verification',
            },
            {
                id: 'open',
                lane: 1,
                row: 2,
                text: 'Open the proof of payment',
            },
            {
                id: 'check',
                lane: 1,
                row: 3,
                kind: 'decision',
                text: 'Is the receipt correct?',
            },
            {
                id: 'delete',
                lane: 1,
                row: 4,
                text: 'Choose Return to participant and say what is wrong',
            },
            {
                id: 'reason',
                lane: 2,
                row: 5,
                text: 'Email the reason and ask for a new receipt',
            },
            {
                id: 'paid',
                lane: 1,
                row: 6,
                text: 'Choose Paid and enter the OR details',
            },
            { id: 'mail', lane: 2, row: 7, text: 'Email the participant' },
            {
                id: 'done',
                lane: 0,
                row: 8,
                kind: 'end',
                text: 'See the payment in My Trainings',
            },
        ],
        links: [
            ...inOrder('send', 'flag', 'open', 'check'),
            ['check', 'delete', 'No'],
            ['check', 'paid', 'Yes'],
            ['delete', 'reason'],
            ['reason', 'send'],
            ...inOrder('paid', 'mail', 'done'),
        ],
    },
    {
        id: 'withdrawal',
        title: 'Withdrawing',
        text: 'A participant asks to withdraw, and the office answers.',
        lanes: ['Participant', 'Field office or HRD', 'OTRS'],
        steps: [
            {
                id: 'ask',
                lane: 0,
                row: 0,
                kind: 'start',
                text: 'Ask to withdraw and say why',
            },
            {
                id: 'keep',
                lane: 2,
                row: 1,
                text: 'Keep the slot and show Asked to withdraw',
            },
            {
                id: 'read',
                lane: 1,
                row: 2,
                text: 'Open Update status and read the reason',
            },
            {
                id: 'decide',
                lane: 1,
                row: 3,
                kind: 'decision',
                text: 'Approve?',
            },
            {
                id: 'cancel',
                lane: 2,
                row: 4,
                kind: 'end',
                text: 'Cancel the registration, free the slot and email the person',
            },
            {
                id: 'decline',
                lane: 1,
                row: 5,
                text: 'Write a remark and decline',
            },
            {
                id: 'stay',
                lane: 0,
                row: 6,
                kind: 'end',
                text: 'Stay registered. The remark arrives by email',
            },
        ],
        links: [
            ...inOrder('ask', 'keep', 'read', 'decide'),
            ['decide', 'cancel', 'Yes'],
            ['decide', 'decline', 'No'],
            ['decline', 'stay'],
        ],
    },
    {
        id: 'attendance',
        title: 'Scanning attendance',
        text: 'For face to face and hybrid trainings. The scanner keeps working without internet.',
        lanes: [
            'Field office or HRD',
            'Helper at the door',
            'Participant',
            'OTRS',
        ],
        steps: [
            {
                id: 'make',
                lane: 0,
                row: 0,
                kind: 'start',
                text: 'Create the scanner link and give it with its code',
            },
            {
                id: 'open',
                lane: 1,
                row: 1,
                text: 'Open the link with internet and type the code',
            },
            {
                id: 'save',
                lane: 3,
                row: 2,
                text: 'Save the participant list on the phone',
            },
            {
                id: 'show',
                lane: 2,
                row: 3,
                text: 'Show the QR code from My Trainings',
            },
            { id: 'scan', lane: 1, row: 4, text: 'Scan the QR code' },
            {
                id: 'online',
                lane: 3,
                row: 5,
                kind: 'decision',
                text: 'Is there internet?',
            },
            {
                id: 'wait',
                lane: 1,
                row: 6,
                text: 'Keep scanning. The scans wait on the phone',
            },
            {
                id: 'record',
                lane: 3,
                row: 7,
                text: 'Record the attendance and the time',
            },
            {
                id: 'review',
                lane: 0,
                row: 8,
                kind: 'end',
                text: 'Check the Attendance tab and correct it by hand',
            },
        ],
        links: [
            ...inOrder('make', 'open', 'save', 'show', 'scan', 'online'),
            ['online', 'wait', 'No'],
            ['online', 'record', 'Yes'],
            ['wait', 'record'],
            ['record', 'review'],
        ],
    },
    {
        id: 'outputs',
        title: 'Training outputs',
        text: 'Collecting and checking the work participants submit for each day.',
        lanes: ['HRD', 'Participant', 'Field office or HRD', 'OTRS'],
        steps: [
            {
                id: 'collect',
                lane: 0,
                row: 0,
                kind: 'start',
                text: 'Choose Collect outputs on the Outputs tab',
            },
            {
                id: 'upload',
                lane: 1,
                row: 1,
                text: 'Upload one file for each day',
            },
            { id: 'open', lane: 2, row: 2, text: 'Open the file' },
            {
                id: 'check',
                lane: 2,
                row: 3,
                kind: 'decision',
                text: 'Is it acceptable?',
            },
            {
                id: 'return',
                lane: 3,
                row: 4,
                text: 'Email the remark written when it was returned',
            },
            {
                id: 'approve',
                lane: 2,
                row: 5,
                kind: 'end',
                text: 'Choose Approve',
            },
        ],
        links: [
            ...inOrder('collect', 'upload', 'open', 'check'),
            ['check', 'return', 'No'],
            ['return', 'upload'],
            ['check', 'approve', 'Yes'],
        ],
    },
    {
        id: 'certificates',
        title: 'Issuing certificates',
        text: 'For people registered in OTRS.',
        hrdOnly: true,
        lanes: ['HRD', 'OTRS', 'Participant'],
        steps: [
            {
                id: 'complete',
                lane: 0,
                row: 0,
                kind: 'start',
                text: 'Mark the participants Completed',
            },
            {
                id: 'format',
                lane: 0,
                row: 1,
                text: 'On the Certificates tab, choose the format and issue',
            },
            {
                id: 'paid',
                lane: 1,
                row: 2,
                kind: 'decision',
                text: 'Paid, or no payment needed?',
            },
            {
                id: 'settle',
                lane: 0,
                row: 3,
                text: 'Choose Check payment and settle it first',
            },
            {
                id: 'make',
                lane: 1,
                row: 4,
                text: 'Make the PDF with a number and a QR code',
            },
            {
                id: 'send',
                lane: 0,
                row: 5,
                text: 'Check the PDFs, then email or download them',
            },
            {
                id: 'get',
                lane: 2,
                row: 6,
                kind: 'end',
                text: 'Open it from the email or the account',
            },
        ],
        links: [
            ...inOrder('complete', 'format', 'paid'),
            ['paid', 'settle', 'No'],
            ['settle', 'format'],
            ['paid', 'make', 'Yes'],
            ...inOrder('make', 'send', 'get'),
        ],
    },
    {
        id: 'evaluations',
        title: 'Speaker evaluations',
        text: 'Participants rate the speakers with the QR code of the day.',
        hrdOnly: true,
        lanes: ['HRD', 'Participant', 'OTRS'],
        steps: [
            {
                id: 'speakers',
                lane: 0,
                row: 0,
                kind: 'start',
                text: 'Add the people to the Speakers page',
            },
            {
                id: 'days',
                lane: 0,
                row: 1,
                text: 'On the Evaluations tab, tick the days each one speaks',
            },
            {
                id: 'code',
                lane: 0,
                row: 2,
                text: 'Show or print the QR code of the day',
            },
            { id: 'scan', lane: 1, row: 3, text: 'Scan the code and log in' },
            {
                id: 'rate',
                lane: 1,
                row: 4,
                text: 'Rate each speaker from 1 to 5',
            },
            {
                id: 'sum',
                lane: 2,
                row: 5,
                text: 'Work out the averages, without names',
            },
            {
                id: 'read',
                lane: 0,
                row: 6,
                kind: 'end',
                text: 'Read the ratings and comments',
            },
        ],
        links: inOrder(
            'speakers',
            'days',
            'code',
            'scan',
            'rate',
            'sum',
            'read',
        ),
    },
    {
        id: 'documents',
        title: 'Documents from a division',
        text: 'A division submits a document entry, and HRD makes it official.',
        hrdOnly: true,
        lanes: ['Division or office', 'HRD', 'OTRS', 'Public'],
        steps: [
            {
                id: 'submit',
                lane: 0,
                row: 0,
                kind: 'start',
                text: 'Submit the entry with the access code from HRD',
            },
            {
                id: 'draft',
                lane: 2,
                row: 1,
                text: 'Save it as a draft with the next number',
            },
            {
                id: 'check',
                lane: 1,
                row: 2,
                kind: 'decision',
                text: 'Are the details correct?',
            },
            { id: 'edit', lane: 1, row: 3, text: 'Edit the draft' },
            { id: 'activate', lane: 1, row: 4, text: 'Choose Activate' },
            {
                id: 'verify',
                lane: 2,
                row: 5,
                text: 'Let its QR code be verified',
            },
            {
                id: 'print',
                lane: 1,
                row: 6,
                text: 'Print the QR code on the document',
            },
            {
                id: 'scan',
                lane: 3,
                row: 7,
                kind: 'end',
                text: 'Scan it to check that it is genuine',
            },
        ],
        links: [
            ...inOrder('submit', 'draft', 'check'),
            ['check', 'edit', 'No'],
            ['check', 'activate', 'Yes'],
            ['edit', 'activate'],
            ...inOrder('activate', 'verify', 'print', 'scan'),
        ],
    },
];
