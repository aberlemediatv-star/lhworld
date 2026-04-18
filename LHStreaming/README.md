# LH Streaming iOS App

Native iOS App für die Laurel & Hardy World Streaming-Plattform.

## Features

- **Netflix-Style UI** - Dunkles Theme mit horizontalen Video-Rows
- **HLS Video Player** - Native AVPlayer mit Streaming-Support
- **Benutzer-Authentifizierung** - Login/Registrierung
- **Favoriten** - Videos zur persönlichen Liste hinzufügen
- **Suche** - Videos durchsuchen und nach Genre filtern
- **Watch History** - Fortschritt wird gespeichert

## Voraussetzungen

- Xcode 15.0+
- iOS 17.0+
- Swift 5.9+

## Installation

1. Öffne das Projekt in Xcode:
   ```bash
   open LHStreaming.xcodeproj
   ```

2. Wähle dein Entwickler-Team unter **Signing & Capabilities**

3. Baue und starte die App (⌘R)

## Konfiguration

### API-Endpunkt ändern

In `Services/APIClient.swift` die `baseURL` anpassen:

```swift
init(baseURL: String = "http://localhost:8087/wp-json/lh-streaming/v1") {
```

Für Produktion:
```swift
init(baseURL: String = "https://lhworld.example.com/wp-json/lh-streaming/v1") {
```

### Lokale Entwicklung

Die App ist für lokale Entwicklung mit `NSAllowsLocalNetworking` konfiguriert.
Für Produktion sollte dies in `Info.plist` angepasst werden.

## Projektstruktur

```
LHStreaming/
├── LHStreamingApp.swift    # App Entry Point
├── ContentView.swift       # Tab Navigation
├── Models/
│   ├── Video.swift         # Video, Genre, VideoSource
│   └── User.swift          # User, Subscription, Auth
├── Services/
│   ├── APIClient.swift     # REST API Client
│   └── AuthManager.swift   # Authentifizierung
├── Utilities/
│   └── Colors.swift        # LH Brand Colors
└── Views/
    ├── HomeView.swift      # Netflix-Style Homepage
    ├── VideoDetailView.swift
    ├── VideoPlayerView.swift
    ├── SearchView.swift
    ├── FavoritesView.swift
    ├── AccountView.swift
    └── LoginView.swift
```

## API-Endpunkte

Die App nutzt folgende WordPress REST API Endpunkte:

| Endpunkt | Beschreibung |
|----------|--------------|
| `GET /videos` | Video-Liste |
| `GET /videos/{id}` | Video-Details |
| `GET /videos/featured` | Featured Videos |
| `GET /videos/search?q=` | Suche |
| `GET /genres` | Genre-Liste |
| `POST /auth/login` | Login |
| `POST /auth/register` | Registrierung |
| `GET /user/favorites` | Favoriten |
| `POST /user/favorites/{id}` | Favorit hinzufügen |
| `DELETE /user/favorites/{id}` | Favorit entfernen |

## Lizenz

Proprietary - IMH Group, Inc.
