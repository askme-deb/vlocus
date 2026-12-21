# Driver app: send location in the background

**For:** the Vlocus driver app developers
**Backend:** already updated (see "What the backend now accepts")
**Priority:** high. Live tracking for admins depends on this.

---

## 1. The problem

The server's location history (`driver_locations`) shows that the app sends a position **only while it is open on screen**:

- While open, it sends every **10–15 seconds**. That rate is fine.
- **No tracking session lasted more than 30 minutes.** Most lasted **under 5 minutes**.
- After that, nothing arrives for hours, even on days with active deliveries. Example: one driver sent 10 positions in 18 hours.

The admin live-tracking map therefore shows where the driver *was* when they last opened the app, not where they are.

The cause is that location updates stop when the app goes to the background, the screen locks, or Android/iOS pauses the app.

The tracking page now shows a "last seen" for each driver: green under 2 min, amber under 15 min, red "no signal" after that. Admins can now see when the app stops sending.

---

## 2. Required behaviour

| When | What the app must do |
|---|---|
| Driver goes **Online**, or has an **active delivery** | Start background location tracking |
| App minimised, screen off, another app open | **Keep sending.** This is the main fix |
| Driver goes **Offline** and has no active delivery | Stop tracking (saves battery, respects privacy) |
| No network | Queue the points on the phone and upload them when the network is back (section 5) |
| Phone restarted while the driver is Online | Resume tracking when the app starts or on boot |

**How often:** every **15–30 seconds** while moving. Use a distance filter of about **50 m**, plus at least one point every **2 minutes** while standing still, so the admin can see the driver is alive.

---

## 3. API to call

Use **only** this endpoint for tracking:

```
POST https://app.vlocus.in/api/driver/update-current-location
Authorization: Bearer <driver's Sanctum token>
Accept: application/json
Content-Type: application/json
```

```json
{
  "latitude": 22.6142156,
  "longitude": 88.2324179,
  "speed": 32.5,
  "recorded_at": "2026-12-21T14:05:09+05:30"
}
```

| Field | Required | Notes |
|---|---|---|
| `latitude` | yes | -90 to 90 |
| `longitude` | yes | -180 to 180 |
| `speed` | no | **km/h** (most SDKs give m/s, so multiply by 3.6). 0–300 |
| `recorded_at` | no | Time the GPS fix was taken, ISO 8601 **with timezone offset**. Send it only for **queued/offline** points (section 5). Leave it out for live points |

**Responses**
- `200` `{"response": true, ...}`: saved.
- `422`: invalid values. Don't retry the same point; drop it.
- `401`: token expired. Stop tracking and ask the driver to log in again.
- `403` / `404`: the user is not a driver, or has no driver profile. Stop tracking.
- Network error or `5xx`: keep the point in the queue and retry later.

**Notes**
- Don't send `0,0`. The server ignores it (that's the phone's "no GPS fix yet" value).
- Skip fixes with poor accuracy (e.g. `accuracy > 100 m`).
- The older `POST /api/driver/update-location` still works and now also saves history, but please move to `update-current-location`.
- If the hosting layer turns an empty POST into a GET, the same URL also accepts `GET ?latitude=..&longitude=..`. Prefer POST with a JSON body.

---

## 4. Platform setup

### Android
1. **Foreground service** with a permanent notification, e.g. *"Vlocus: sharing your location for deliveries"*. Without it, Android stops location updates within minutes of leaving the app.
   - Manifest: `FOREGROUND_SERVICE`, `FOREGROUND_SERVICE_LOCATION` (Android 14+), and the service with `android:foregroundServiceType="location"`.
2. Permissions:
   - `ACCESS_FINE_LOCATION`, `ACCESS_COARSE_LOCATION`
   - `ACCESS_BACKGROUND_LOCATION`. The user must choose **"Allow all the time"** in Settings. Android 11+ doesn't offer it in the first dialog, so show a screen explaining why, then open the app's location settings.
   - `POST_NOTIFICATIONS` (Android 13+), so the foreground-service notification is shown.
3. **Battery optimisation:** ask the driver to set the app to *"Unrestricted / Don't optimise"* (`REQUEST_IGNORE_BATTERY_OPTIMIZATIONS`). On Xiaomi, Oppo, Vivo, Realme and Samsung, also enable **Autostart** and turn off "Pause app activity if unused". These phones are common among our drivers and kill background apps aggressively.
4. `RECEIVE_BOOT_COMPLETED` to restart tracking after a reboot if the driver was Online.

### iOS
1. In `Info.plist`, add `UIBackgroundModes` → `location`.
2. Add `NSLocationAlwaysAndWhenInUseUsageDescription` and `NSLocationWhenInUseUsageDescription` with a clear reason.
3. Request **Always** permission. Set `allowsBackgroundLocationUpdates = true` and `pausesLocationUpdatesAutomatically = false`, and set `showsBackgroundLocationIndicator = true`.

---

## 5. Offline queue

Drivers often lose network on highways. Don't throw points away:

1. Save each fix to local storage (SQLite/MMKV/AsyncStorage) with its own `recorded_at`.
2. Upload in **time order**, oldest first, one request per point. Remove a point from the queue on `200` or `422`.
3. Cap the queue at about 2,000 points or 24 hours, and drop the oldest first.
4. **Live** points (sent the moment they are taken) don't need `recorded_at`.

The server stores queued points at their real time, so route history and reports are correct. It moves the live map marker only if the point is newer than the last one, so an old queued point never makes the truck jump backwards. A wrong phone clock (time in the future, or older than 7 days) is replaced with the server time.

---

## 6. Suggested implementation (React Native)

Any of these works; pick what matches the project:

- **`react-native-background-geolocation`** (Transistor Software): handles the foreground service, the Android OEM quirks, motion detection, the offline queue and HTTP upload out of the box. The most reliable option, but it needs a paid licence for Android release builds.
- **Expo:** `expo-location` `startLocationUpdatesAsync(TASK, {...})` together with `expo-task-manager`. Set `foregroundService: { notificationTitle, notificationBody }`, `timeInterval: 15000`, `distanceInterval: 50`, `accuracy: Location.Accuracy.High`, `pausesUpdatesAutomatically: false`, `showsBackgroundLocationIndicator: true`.
- **Bare React Native:** a native foreground service (Kotlin) using `FusedLocationProviderClient` on Android, and `CLLocationManager` on iOS.

Outline (Expo version):

```js
TaskManager.defineTask(TRACKING_TASK, async ({ data, error }) => {
  if (error || !data?.locations?.length) return;
  for (const loc of data.locations) {
    if (loc.coords.accuracy > 100) continue;
    const point = {
      latitude: loc.coords.latitude,
      longitude: loc.coords.longitude,
      speed: loc.coords.speed != null && loc.coords.speed >= 0 ? +(loc.coords.speed * 3.6).toFixed(1) : null,
      recorded_at: new Date(loc.timestamp).toISOString(),
    };
    await sendOrQueue(point);   // POST now; on network/5xx error, queue it
  }
});
```

The background task runs without the UI. Read the auth token from secure storage inside the task, not from React state.

---

## 7. How to test

1. Log in as a driver, go Online, then **lock the phone for 15 minutes** while moving (or use a mock-location app).
2. On the admin **Live Tracking** page, the driver should stay **green** ("just now" or under 2 min) the whole time.
3. Turn on airplane mode for 5 minutes, then turn it off. The queued points should appear in route history at their real times, and the marker should jump to the latest position.
4. Repeat on at least one Xiaomi/Oppo/Vivo phone and one Samsung phone.
5. Go Offline. Updates must stop and the notification must disappear.

**Server-side check** (backend team), to count the pings per driver today:
```sql
SELECT driver_id, COUNT(*) pings, MIN(created_at), MAX(created_at)
FROM driver_locations WHERE created_at >= CURDATE() GROUP BY driver_id;
```
A driver online for 8 hours at one ping per 15–30 s should have roughly 1,000–2,000 rows.

---

## 8. What the backend now accepts

- `update-current-location` and `update-location` both save history. Both accept the optional `speed` and `recorded_at`.
- A new column, `drivers.location_updated_at`, records when the app last sent a position. The admin tracking page shows it as "last seen".
- `0,0` fixes are ignored, and out-of-range coordinates are rejected with `422`.
