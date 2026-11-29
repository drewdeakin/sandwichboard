# Part 9b: levels, badges and the monthly draw

Run `sql/part-9b.sql` (after 9a). Then **Manage > Award past points** (9a) also catches badges up as it runs; badges are otherwise checked each time points are awarded.

## Levels
From total points: Regular 0, Local 100, Insider 300, Legend 800 (`points_levels()` in `modules/sandwichboard/rewards.php`). The level shows on the account page with progress to the next one, and beside the author on published reviews and tips.

## Badges (earned once, kept even if a contribution is later hidden)
First review (1 review), Menu hunter (5 tips), Neighbourhood regular (reviews of 3 different places in one suburb), Around Aotearoa (reviews in 3 cities), Photographer (5 published photos; counts from 8d), Connector (2 invited people joined). Progress for unearned ones shows on the account page.

## Monthly draw: `/admin/draw/`
- Entries = points earned in that calendar month (NZ time), 1 point = 1 ticket. Taken-back points, deleted accounts and members without a username don't count.
- Set a prize (members see it on their account page), draw once per month, "Draw again" picks a different winner. Past months can still be drawn. Winner's email is shown so you can contact them.
- Past winners' usernames appear to members as "Last winner".

If the 9b tables are missing, points still work and the extra sections are simply hidden.
