# Part 8d: photos from members

Run `sql/part-8d.sql` (adds `place_image.image_user_id`). Until it's run, the form doesn't show and nothing breaks.

## Members
- A place page has an **Add a photo** form (login and a username needed): photo (JPG, PNG or WebP, up to 12MB), what it shows, an optional caption, and a tick-box confirming it's theirs to share. The credit is their username.
- The photo is re-encoded and shrunk the same way as an admin upload (1600px, 480px thumbnail, GPS/metadata stripped, rotation fixed) and saved as **Pending**. It isn't public until approved.
- Limits: 5 photos a day, 10 waiting for approval at once, 3 per place per member; a place still has its overall cap of 30.
- **Account > Your reviews** now has a "Your photos" list with each photo's status and a Delete button (deleting a published photo takes its points back).

## Admin
- **Member photos** (`/admin/photos/`, also a dashboard tile showing how many are waiting): thumbnail, place, who sent it, with Publish, Hide and Delete. The place's gallery editor still works for setting a cover or editing the caption, and shows member photos as Pending/Published like any other.
- Publishing earns the member the photo points (default 10, `"points": { "photo": 10 }`). Hiding or deleting takes them back; publishing again restores them. "Award past points" on `/admin/points/` also covers published member photos. Photos you add yourself in the gallery never earn points.
- With part 9b, 5 published photos earn the **Photographer** badge.

## Server settings
Phone photos are big. In `php.ini` make sure `upload_max_filesize` is at least `12M` and `post_max_size` at least `13M` (and `memory_limit` 256M or more for resizing). If a photo exceeds the limit the member sees "bigger than this server allows" rather than an error page.
