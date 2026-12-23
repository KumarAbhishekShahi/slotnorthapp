<?php

declare(strict_types=1);

// Demo only. Invented clinics for the directory page. Only the first can be booked.
// slug, name, city, province, services, languages, colour, picture

return [
    ['maple-lane-demo', 'Maple Lane Physio (Demo)', 'Ottawa', 'ON', ['physio', 'massage'], ['English', 'Français', 'Español'], 'mint', 'maple'],
    [null, 'Harbour Sample Chiropractic', 'Toronto', 'ON', ['chiro', 'massage'], ['English', '中文'], 'sky', 'bone'],
    [null, 'Peel Fictional Therapy', 'Brampton', 'ON', ['physio'], ['English', 'ਪੰਜਾਬੀ', 'हिन्दी'], 'sun', 'muscle'],
    [null, 'Quiet Pine Counselling (Sample)', 'Sudbury', 'ON', ['counselling'], ['English', 'Français'], 'lilac', 'brain'],
    [null, 'Pacific Example Physio', 'Vancouver', 'BC', ['physio', 'massage'], ['English', '中文', 'ਪੰਜਾਬੀ'], 'coral', 'walk'],
    [null, 'Prairie Placeholder Wellness', 'Calgary', 'AB', ['massage', 'counselling'], ['English', 'Español'], 'sky', 'massage'],
];
