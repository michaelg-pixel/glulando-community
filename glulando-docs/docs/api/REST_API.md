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

Vollständige API-Docs: [API Reference](./API_REFERENCE.md)
