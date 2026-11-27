# Inspector App API (v1)

Base URL
- Local (phone on the same WiFi): `http://<laptop-ip>:8000/api/v1`
- Production: `https://system.miyyainspection.com/api/v1`

All requests and responses are JSON (except photo upload, which is multipart).
Send `Accept: application/json` on every request.
Every endpoint except login needs `Authorization: Bearer <token>`.

Rate limits: login 5 attempts per minute per account and IP; everything else 300 requests per minute per user.

---

## Auth

### POST /auth/login
```json
{ "login": "staff@example.com or username", "password": "...", "device_name": "Pixel 7 - Ali" }
```
200
```json
{ "token": "12|abc...", "user": { "id": 3, "name": "Ali", "email": "...", "role": "staff" } }
```
422 wrong credentials (`errors.login`), 429 too many attempts.
Store the token securely on the phone. It does not expire; it is removed on logout.

### GET /auth/me
200 `{ "user": { ... } }`. Use to check the token is still valid.

### POST /auth/logout
Revokes only this phone's token. 200 `{ "success": true }`.

---

## Download (before going to site)

### GET /download
Returns only inspections the user is assigned to (Inspection "staff" field in the web).

```json
{
  "server_time": "2026-11-22T08:12:00+08:00",
  "user": { "id": 3, "name": "Ali" },
  "lists": {
    "defects":   ["Hollow", "Crack/Chipped", "..."],
    "locations": ["Car Porch", "..."],
    "elements":  ["Wall", "..."]
  },
  "inspections": [
    {
      "id": 1,
      "title": "rumah 1",
      "client_name": "...",
      "address": "...",
      "state": "Selangor",
      "type": "...",
      "cover_image_url": "https://.../storage/...",
      "layout_image_url": "https://.../storage/...",
      "layout_focus": { "x": 28.7, "y": 1.5, "w": 37.3, "h": 98.5 },
      "updated_at": "...",
      "defects": [ { "...": "see Defect object" } ]
    }
  ]
}
```
- `lists.defects` is in the order set by the office in Master Lists. Show the first 10 as large buttons; the rest under "More defects".
- The app must download `layout_image_url` for every inspection and keep it on the phone, so pins can be placed offline. It points to the sharpened copy for the app (`*_hd.jpg`, 1500x2000) when one exists, otherwise the normal 600x800 layout that the PDF uses. Both have the same framing, so pin percentages are the same on either.
- `layout_focus` is where the drawing sits in that picture, in percent. Open the plan zoomed to this box. `null` means the drawing already fills the picture.

### Defect object
```json
{
  "id": 12,
  "uuid": "6f1c...",
  "inspection_id": 1,
  "defect": "Hollow",
  "location": null,
  "element": null,
  "remarks": null,
  "mark_x": 45.5,
  "mark_y": 60.0,
  "photo_count": 2,
  "photo_urls": ["https://.../storage/defects/...jpg"],
  "needs_completion": true,
  "created_at": "...",
  "updated_at": "..."
}
```
`mark_x` / `mark_y` are percentages (0-100) of the layout image width and height, the same as the web form.

---

## Upload (after the inspection)

Upload in this order for each saved defect:
1. the defect;
2. each of its photos, one request per photo.

Both calls are safe to retry. Mark something as synced on the phone only after a 200 or 201.

### POST /inspections/{inspection_id}/defects
```json
{
  "uuid": "generated on the phone when the defect is saved",
  "defect": "Hollow",
  "mark_x": 45.5,
  "mark_y": 60,
  "recorded_at": "2026-11-22T10:15:00+08:00"
}
```
- 201 created, body `{ "data": Defect }`.
- 200 already received earlier (retry). Returns the server copy unchanged; office edits are never overwritten.
- 403 not assigned to this inspection.
- 409 the uuid already belongs to another inspection.
- 422 validation errors.

### POST /defects/{uuid}/photos (multipart/form-data)
Fields:
- `photo`: jpg, png or webp, up to 10 MB. Compress on the phone first: square crop, 800 x 800, JPEG quality about 85, the same as the web form.
- `photo_key`: a uuid generated on the phone for this photo.

Responses:
- 201 stored, body `{ "data": Defect }` with the new `photo_count`.
- 200 this `photo_key` was already stored (retry).
- 422 not an image, or the defect already has 4 photos.
- 403 not assigned, 404 unknown defect uuid (upload the defect first).

---

## Errors
Laravel's standard JSON errors:
```json
{ "message": "The defect field is required.", "errors": { "defect": ["The defect field is required."] } }
```
401 means the token is missing or revoked: send the user to the login screen, but keep unsynced data on the phone.
