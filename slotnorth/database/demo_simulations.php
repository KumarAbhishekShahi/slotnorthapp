<?php

declare(strict_types=1);

// Invented conversations for the "Simulate" buttons and the sample clinic. Nobody here is real.

return [
    // What the caller says. The answers come from the assistant itself, in the sample calendar.
    'calls' => [
        ['en-CA', 'phone', ['Hi, I need a physiotherapy treatment tomorrow afternoon', 'the first one', 'yes please', 'no thank you']],
        ['fr-CA', 'phone', ['Bonjour, je voudrais un massage de 30 minutes vendredi matin', 'la première', 'oui', 'non merci']],
        ['en-CA', 'chat', ['What are your prices?', 'no', 'Where are you?', 'no thanks']],
        ['en-CA', 'phone', ['Can you move my appointment to next week?', 'the first one', 'yes', 'no thanks']],
        ['en-CA', 'phone', ['I want a one hour massage as soon as possible', 'the second one', 'yes', 'no thanks']],
        ['en-CA', 'phone', ['I need to cancel my appointment', 'yes', 'no thanks']],
        ['en-CA', 'chat', ['Can I talk to someone?', 'Please call me about parking for a van', 'no thanks']],
        ['fr-CA', 'chat', ['Combien ça coûte?', 'non', 'non merci']],
        ['en-CA', 'phone', ['I have chest pain']],
    ],
    // One message from a patient, and the answer from the desk (null: still waiting for one).
    'messages' => [
        ['Is there somewhere to lock my bike?', 'Yes, there is a rack beside the front door.'],
        ['I am running about ten minutes late today, sorry!', null],
        ['Could you send me a receipt for my last visit?', 'Of course. It is on your page, under Invoices.'],
        ['Est-ce que je peux venir avec ma fille?', 'Oui, bien sûr. La salle d\'attente a un coin pour enfants.'],
        ['Do I need to wear shorts for the assessment?', null],
        ['Thank you for fitting me in yesterday.', null],
        ['Can I change my email reminders to text?', 'Yes. Use the link "Change message choices" in any email.'],
        ['Is the lift working this week?', null],
    ],
    // Finished calls in the sample clinic: patient (order of section 7, null: new caller), channel, outcome, when, who speaks first after the greeting.
    'past_calls' => [
        [6, 'phone', 'moved', '-28 hours', ['caller' => 'I have to move my visit, I am away that day.', 'agent' => 'No problem. I have these times: Monday at 9:00 a.m.; Tuesday at 1:15 p.m. Which one would you like?', 'caller ' => 'Tuesday please.', 'agent ' => 'Done. Your visit is now on Tuesday at 1:15 p.m.']],
        [10, 'phone', 'cancelled', '-31 hours', ['caller' => 'Please cancel my appointment.', 'agent' => 'Shall I cancel it?', 'caller ' => 'Yes.', 'agent ' => 'Your visit is cancelled. The time will be offered to the next person waiting.']],
        [3, 'chat', 'waitlist', '-34 hours', ['caller' => 'Nothing suits me this week. Can you tell me if something opens?', 'agent' => 'You are on the waitlist. We will write to you if a time opens.']],
        [null, 'phone', 'emergency', '-46 hours', ['caller' => 'My father has chest pain.', 'agent' => 'This may be an emergency. Please hang up and call 911 now.']],
        [1, 'chat', 'booked', '-50 hours', ['caller' => 'Je voudrais une évaluation jeudi matin.', 'agent' => 'C\'est fait. Votre rendez-vous est confirmé.']],
    ],
    // Patient (order of section 7), what they wrote, what the desk answered, hours ago.
    'past_messages' => [
        [6, 'My back feels better after the walks. See you next week!', 'Good to hear, Owen. See you then.', 30],
        [7, 'Can I pay for two visits together?', 'Yes, you can pay both from your page.', 28],
        [8, 'Is there parking for a van?', null, 5],
        [10, 'Could I have an earlier time if somebody cancels?', 'You are on the waitlist now. We will write to you.', 49],
        [11, 'Do you have a copy of my exercises?', null, 2],
    ],
];
