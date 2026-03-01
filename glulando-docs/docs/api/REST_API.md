# 📡 REST API

## Base URL
```
https://glulando.de/api/v1
```

## Authentication
```http
Authorization: Bearer {jwt_token}
```

## Endpoints

### Users
```http
GET    /users/{id}
POST   /users
PATCH  /users/{id}
DELETE /users/{id}
```

### Posts
```http
GET    /posts
POST   /posts
PATCH  /posts/{id}
DELETE /posts/{id}
```

### Courses
```http
GET    /courses
GET    /courses/{id}
POST   /courses
```

### 1:1 Coaching (Member)
```http
GET    /coaching/sessions
GET    /coaching/sessions/{id}
POST   /coaching/sessions/{id}/messages
POST   /coaching/sessions/{id}/read
```

### 1:1 Coaching (Admin)
```http
GET    /admin/coaching/sessions
POST   /admin/coaching/sessions
GET    /admin/coaching/sessions/{id}
PATCH  /admin/coaching/sessions/{id}
POST   /admin/coaching/sessions/{id}/messages
POST   /admin/coaching/sessions/{id}/end
```

### Gruppen-Coaching (Member)
```http
GET    /group-coaching                          # Verfuegbare Raeume
POST   /group-coaching/{id}/join                # Raum beitreten
POST   /group-coaching/{id}/leave               # Raum verlassen
POST   /group-coaching/{id}/messages            # Nachricht senden (+ KI-Antwort)
GET    /group-coaching/{id}/messages             # Polling (after_id=X)
POST   /group-coaching/{id}/hand-raise          # Hand heben
DELETE /group-coaching/{id}/hand-raise           # Hand senken
```

### Gruppen-Coaching (Admin)
```http
GET    /admin/group-coaching                     # Alle Raeume
POST   /admin/group-coaching                     # Raum erstellen
PATCH  /admin/group-coaching/{id}                # Raum bearbeiten
PATCH  /admin/group-coaching/{id}/status         # Status aendern (draft→live→ended)
GET    /admin/group-coaching/{id}/participants   # Teilnehmer + Hand-Raises
PATCH  /admin/group-coaching/{id}/participants/{userId}/status  # Mute/Kick
PATCH  /admin/group-coaching/{id}/hand-raises/{raiseId}         # Approve/Dismiss
PATCH  /admin/group-coaching/{id}/moderation/{messageId}        # Approve/Reject
```

Vollstaendige API-Docs: [API Reference](./API_REFERENCE.md)
