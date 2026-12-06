# Emberlyn

> A private couple ecosystem app — moments, memory and shared money.

`Expo` · `React Native` · `TypeScript` · `Redux Toolkit` · `PHP 8.3` · `MySQL`

---

## Overview

Emberlyn is a private space for two people: shared moments, a memory timeline and (in later phases) a
shared vault, finance and a small AI assistant. The backend is deliberately framework-free PHP with a
hand-rolled router and HS256 JWT so the whole authentication path is auditable.

## Features

- JWT authentication with partner pairing
- Redux Toolkit state on the client
- Expo (React Native) app with typed API client
- Foundation designed to scale to 10 planned phases

## Tech Stack

- Expo
- React Native
- TypeScript
- Redux Toolkit
- PHP 8.3
- MySQL

## Project Structure

```
emberlynapp/
├── app/` — Expo app
├── `backend/` — framework-free PHP API
├── `manage/` — admin surface
├── `docs/` — phase plan
```

## Getting Started

```bash
git clone https://github.com/codebyhweb/emberlynapp
```

```
cd backend && cp .env.example .env
```

```
cd frontend && npm install && npx expo start
```

## Configuration

Secrets are never committed. Copy `.env.example` to `.env` and supply your own values.



## License

MIT — see [LICENSE](LICENSE).

---

Built by [CodeByHWeb](https://github.com/codebyhweb).
