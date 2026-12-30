/** The questions on the public Help page. When a participant screen changes, change the answer here too. */
export const PUBLIC_QUESTIONS = [
    {
        question: 'Do I need an account to register?',
        answer: 'Yes. Create one with your email address and the 6-digit code sent to it, or select Continue with Google if the login page shows it. Your account then keeps your registrations, payments and certificates together.',
    },
    {
        question:
            'I joined a CSC NCR training before. Do I need a new account?',
        answer: 'No. Set a password using the same email address, and your earlier trainings appear. If you can no longer open that email address, contact HRD.',
    },
    {
        question: 'When is my slot confirmed?',
        answer: 'When HRD confirms your payment. Upload your receipt in My Trainings, and the page shows when it is confirmed. A free training needs no payment.',
    },
    {
        question: 'Can I add a training to my calendar?',
        answer: 'Yes. In My Trainings, select Add to calendar, then your calendar. If the schedule changes later, change or delete the entry yourself: it does not update on its own.',
    },
    {
        question: 'How do I join an online training?',
        answer: 'Open My Trainings and select Join online. The button appears once HRD adds the link, if your payment is confirmed, the training is free, or you have a promissory note.',
    },
    {
        question: 'How is my attendance recorded?',
        answer: 'Face to face: show the QR code from your account at the venue. Online: scan the code the host shows, log in and select Check in. Online check-in needs a confirmed payment, a free training or a promissory note.',
    },
    {
        question: 'How do I withdraw or ask for a refund?',
        answer: 'In My Trainings, find the training and select Withdraw, before the day it starts. HRD reviews your request. If you have already paid, you can ask for a refund there once the registration is cancelled.',
    },
    {
        question: 'Where is my certificate?',
        answer: 'Log in and open Certificates. If it is not there yet, the page shows what it is waiting for.',
    },
] as const;
