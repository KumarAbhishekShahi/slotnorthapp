<?php

declare(strict_types=1);

// Starter forms, copied by clinics. The health history follows section 6. The other three, and the list of
// health conditions, are drafts. A regulated professional must review all of them before the pilot.

return [
    [
        'name' => 'Health history',
        'structure' => [
            'steps' => [
                [
                    'key' => 'about',
                    'questions' => [
                        ['key' => 'preferred_name', 'type' => 'short_text', 'required' => false],
                        ['key' => 'pronouns', 'type' => 'short_text', 'required' => false],
                        ['key' => 'contact_name', 'type' => 'short_text', 'required' => true],
                        ['key' => 'contact_phone', 'type' => 'short_text', 'required' => true],
                    ],
                ],
                [
                    'key' => 'reason',
                    'questions' => [
                        ['key' => 'help_with', 'type' => 'long_text', 'required' => true],
                        [
                            'key' => 'where',
                            'type' => 'body_areas',
                            'required' => false,
                            'options' => ['head', 'neck', 'shoulder', 'arm', 'hand', 'upper_back', 'lower_back', 'hip', 'knee', 'leg', 'foot', 'other'],
                        ],
                        ['key' => 'since', 'type' => 'single', 'required' => true, 'options' => ['week', 'month', 'year', 'longer']],
                    ],
                ],
                [
                    'key' => 'health',
                    'questions' => [
                        [
                            'key' => 'conditions',
                            'type' => 'multiple',
                            'required' => true,
                            'options' => ['heart', 'pressure', 'diabetes', 'arthritis', 'fracture', 'surgery', 'cancer', 'none'],
                        ],
                        ['key' => 'pregnant', 'type' => 'single', 'required' => false, 'options' => ['yes', 'no', 'skip']],
                    ],
                ],
                [
                    'key' => 'medicines',
                    'questions' => [
                        ['key' => 'medicines', 'type' => 'long_text', 'required' => false],
                        ['key' => 'allergies', 'type' => 'long_text', 'required' => true],
                    ],
                ],
                ['key' => 'goals', 'questions' => [
                        ['key' => 'goals', 'type' => 'long_text', 'required' => false],
                    ]],
                ['key' => 'agreement', 'questions' => [
                        ['key' => 'agree', 'type' => 'signature', 'required' => true],
                    ]],
            ],
        ],
        'strings' => [
            'en-CA' => [
                'title' => 'Health history',
                'steps' => [
                    'about' => 'About you',
                    'reason' => 'Reason for visit',
                    'health' => 'Health',
                    'medicines' => 'Medicines and allergies',
                    'goals' => 'Goals',
                    'agreement' => 'Agreement',
                ],
                'questions' => [
                    'preferred_name' => ['text' => 'Preferred name'],
                    'pronouns' => ['text' => 'Pronouns'],
                    'contact_name' => ['text' => 'Emergency contact name'],
                    'contact_phone' => ['text' => 'Emergency contact phone'],
                    'help_with' => ['text' => 'What would you like help with?'],
                    'where' => [
                        'text' => 'Where do you feel it?',
                        'options' => [
                            'head' => 'Head',
                            'neck' => 'Neck',
                            'shoulder' => 'Shoulder',
                            'arm' => 'Arm or elbow',
                            'hand' => 'Hand or wrist',
                            'upper_back' => 'Upper back',
                            'lower_back' => 'Lower back',
                            'hip' => 'Hip',
                            'knee' => 'Knee',
                            'leg' => 'Leg',
                            'foot' => 'Foot or ankle',
                            'other' => 'Another area',
                        ],
                    ],
                    'since' => [
                        'text' => 'When did it start?',
                        'options' => ['week' => 'This week', 'month' => 'This month', 'year' => 'This year', 'longer' => 'Longer ago'],
                    ],
                    'conditions' => [
                        'text' => 'Have you had any of these?',
                        'options' => [
                            'heart' => 'Heart problem',
                            'pressure' => 'High blood pressure',
                            'diabetes' => 'Diabetes',
                            'arthritis' => 'Arthritis',
                            'fracture' => 'Broken bone',
                            'surgery' => 'Surgery',
                            'cancer' => 'Cancer',
                            'none' => 'None of these',
                        ],
                    ],
                    'pregnant' => [
                        'text' => 'Are you pregnant, or could you be?',
                        'options' => ['yes' => 'Yes', 'no' => 'No', 'skip' => 'Prefer not to say'],
                    ],
                    'medicines' => ['text' => 'List medicines you take'],
                    'allergies' => ['text' => 'List allergies', 'help' => 'If you have none, write “none”.'],
                    'goals' => ['text' => 'What do you want to be able to do?'],
                    'agree' => ['text' => 'I confirm these answers are correct to the best of my knowledge.'],
                ],
            ],
            'fr-CA' => [
                'title' => 'Antécédents de santé',
                'steps' => [
                    'about' => 'À propos de vous',
                    'reason' => 'Raison de la visite',
                    'health' => 'Santé',
                    'medicines' => 'Médicaments et allergies',
                    'goals' => 'Objectifs',
                    'agreement' => 'Accord',
                ],
                'questions' => [
                    'preferred_name' => ['text' => 'Prénom usuel'],
                    'pronouns' => ['text' => 'Pronoms'],
                    'contact_name' => ['text' => 'Nom de la personne à joindre en cas d\'urgence'],
                    'contact_phone' => ['text' => 'Téléphone de la personne à joindre en cas d\'urgence'],
                    'help_with' => ['text' => 'Pour quelle raison consultez-vous?'],
                    'where' => [
                        'text' => 'Où le ressentez-vous?',
                        'options' => [
                            'head' => 'Tête',
                            'neck' => 'Cou',
                            'shoulder' => 'Épaule',
                            'arm' => 'Bras ou coude',
                            'hand' => 'Main ou poignet',
                            'upper_back' => 'Haut du dos',
                            'lower_back' => 'Bas du dos',
                            'hip' => 'Hanche',
                            'knee' => 'Genou',
                            'leg' => 'Jambe',
                            'foot' => 'Pied ou cheville',
                            'other' => 'Une autre région',
                        ],
                    ],
                    'since' => [
                        'text' => 'Quand cela a-t-il commencé?',
                        'options' => ['week' => 'Cette semaine', 'month' => 'Ce mois-ci', 'year' => 'Cette année', 'longer' => 'Il y a plus longtemps'],
                    ],
                    'conditions' => [
                        'text' => 'Avez-vous déjà eu l\'un des problèmes suivants?',
                        'options' => [
                            'heart' => 'Problème cardiaque',
                            'pressure' => 'Haute pression',
                            'diabetes' => 'Diabète',
                            'arthritis' => 'Arthrite',
                            'fracture' => 'Fracture',
                            'surgery' => 'Chirurgie',
                            'cancer' => 'Cancer',
                            'none' => 'Aucun de ces problèmes',
                        ],
                    ],
                    'pregnant' => [
                        'text' => 'Êtes-vous enceinte, ou pourriez-vous l\'être?',
                        'options' => ['yes' => 'Oui', 'no' => 'Non', 'skip' => 'Je préfère ne pas répondre'],
                    ],
                    'medicines' => ['text' => 'Médicaments que vous prenez'],
                    'allergies' => ['text' => 'Allergies', 'help' => 'Si vous n\'en avez pas, écrivez « aucune ».'],
                    'goals' => ['text' => 'Que souhaitez-vous pouvoir faire?'],
                    'agree' => ['text' => 'Je confirme que ces réponses sont exactes au meilleur de ma connaissance.'],
                ],
            ],
        ],
    ],
    [
        'name' => 'Consent to treatment',
        'structure' => [
            'steps' => [
                [
                    'key' => 'consent',
                    'questions' => [
                        ['key' => 'explained', 'type' => 'yes_no', 'required' => true],
                        ['key' => 'questions', 'type' => 'long_text', 'required' => false],
                        ['key' => 'may_stop', 'type' => 'yes_no', 'required' => true],
                    ],
                ],
                ['key' => 'agreement', 'questions' => [
                        ['key' => 'agree', 'type' => 'signature', 'required' => true],
                    ]],
            ],
        ],
        'strings' => [
            'en-CA' => [
                'title' => 'Consent to treatment',
                'steps' => ['consent' => 'Your consent', 'agreement' => 'Agreement'],
                'questions' => [
                    'explained' => ['text' => 'Has someone explained the treatment, its benefits and its risks to you?'],
                    'questions' => ['text' => 'What questions do you still have?'],
                    'may_stop' => ['text' => 'Do you understand that you can stop at any time?'],
                    'agree' => ['text' => 'I agree to the treatment that was explained to me.'],
                ],
            ],
            'fr-CA' => [
                'title' => 'Consentement au traitement',
                'steps' => ['consent' => 'Votre consentement', 'agreement' => 'Accord'],
                'questions' => [
                    'explained' => ['text' => 'Quelqu\'un vous a-t-il expliqué le traitement, ses avantages et ses risques?'],
                    'questions' => ['text' => 'Quelles questions avez-vous encore?'],
                    'may_stop' => ['text' => 'Comprenez-vous que vous pouvez arrêter en tout temps?'],
                    'agree' => ['text' => 'J\'accepte le traitement qui m\'a été expliqué.'],
                ],
            ],
        ],
    ],
    [
        'name' => 'Counselling intake',
        'structure' => [
            'steps' => [
                [
                    'key' => 'reason',
                    'questions' => [
                        ['key' => 'help_with', 'type' => 'long_text', 'required' => true],
                        ['key' => 'before', 'type' => 'yes_no', 'required' => false],
                        [
                            'key' => 'before_help',
                            'type' => 'long_text',
                            'required' => false,
                            'show_if' => ['question' => 'before', 'value' => 'yes'],
                        ],
                    ],
                ],
                [
                    'key' => 'contact',
                    'questions' => [
                        ['key' => 'leave_message', 'type' => 'yes_no', 'required' => true],
                        ['key' => 'contact_name', 'type' => 'short_text', 'required' => true],
                        ['key' => 'contact_phone', 'type' => 'short_text', 'required' => true],
                    ],
                ],
                ['key' => 'agreement', 'questions' => [
                        ['key' => 'agree', 'type' => 'signature', 'required' => true],
                    ]],
            ],
        ],
        'strings' => [
            'en-CA' => [
                'title' => 'Counselling intake',
                'steps' => ['reason' => 'Reason for visit', 'contact' => 'How to reach you', 'agreement' => 'Agreement'],
                'questions' => [
                    'help_with' => ['text' => 'What would you like to talk about?'],
                    'before' => ['text' => 'Have you seen a counsellor before?'],
                    'before_help' => ['text' => 'What helped, and what did not?'],
                    'leave_message' => ['text' => 'May we leave a voice message?'],
                    'contact_name' => ['text' => 'Emergency contact name'],
                    'contact_phone' => ['text' => 'Emergency contact phone'],
                    'agree' => ['text' => 'I confirm these answers are correct to the best of my knowledge.'],
                ],
            ],
            'fr-CA' => [
                'title' => 'Accueil en counseling',
                'steps' => ['reason' => 'Raison de la visite', 'contact' => 'Comment vous joindre', 'agreement' => 'Accord'],
                'questions' => [
                    'help_with' => ['text' => 'De quoi aimeriez-vous parler?'],
                    'before' => ['text' => 'Avez-vous déjà consulté un conseiller?'],
                    'before_help' => ['text' => 'Qu\'est-ce qui vous a aidé, et qu\'est-ce qui ne vous a pas aidé?'],
                    'leave_message' => ['text' => 'Pouvons-nous laisser un message vocal?'],
                    'contact_name' => ['text' => 'Nom de la personne à joindre en cas d\'urgence'],
                    'contact_phone' => ['text' => 'Téléphone de la personne à joindre en cas d\'urgence'],
                    'agree' => ['text' => 'Je confirme que ces réponses sont exactes au meilleur de ma connaissance.'],
                ],
            ],
        ],
    ],
    [
        'name' => 'Returning patient update',
        'structure' => [
            'steps' => [
                [
                    'key' => 'changes',
                    'questions' => [
                        ['key' => 'changed', 'type' => 'yes_no', 'required' => true],
                        [
                            'key' => 'what_changed',
                            'type' => 'long_text',
                            'required' => true,
                            'show_if' => ['question' => 'changed', 'value' => 'yes'],
                        ],
                        ['key' => 'new_medicines', 'type' => 'long_text', 'required' => false],
                    ],
                ],
                ['key' => 'agreement', 'questions' => [
                        ['key' => 'agree', 'type' => 'signature', 'required' => true],
                    ]],
            ],
        ],
        'strings' => [
            'en-CA' => [
                'title' => 'Returning patient update',
                'steps' => ['changes' => 'What has changed', 'agreement' => 'Agreement'],
                'questions' => [
                    'changed' => ['text' => 'Has anything about your health changed since your last visit?'],
                    'what_changed' => ['text' => 'What has changed?'],
                    'new_medicines' => ['text' => 'New medicines or allergies'],
                    'agree' => ['text' => 'I confirm these answers are correct to the best of my knowledge.'],
                ],
            ],
            'fr-CA' => [
                'title' => 'Mise à jour pour patient de retour',
                'steps' => ['changes' => 'Ce qui a changé', 'agreement' => 'Accord'],
                'questions' => [
                    'changed' => ['text' => 'Votre santé a-t-elle changé depuis votre dernière visite?'],
                    'what_changed' => ['text' => 'Qu\'est-ce qui a changé?'],
                    'new_medicines' => ['text' => 'Nouveaux médicaments ou nouvelles allergies'],
                    'agree' => ['text' => 'Je confirme que ces réponses sont exactes au meilleur de ma connaissance.'],
                ],
            ],
        ],
    ],
];
