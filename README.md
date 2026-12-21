# CampusPulse: Student Complaint & Service Portal

CampusPulse lets students report campus service problems (Wi-Fi, academics, library, hostel, transport) and lets administrators track them until they are resolved.

## Features

- **Campus feed** of complaints, with votes, comments and "seen" status
- **Photo attachments** on new complaints
- **Automatic routing** to the responsible department, with an SLA deadline
- **Audit history** of status and priority changes
- **Admin tools:** Kanban triage, SLA & analytics view
- **Interactive campus map**
- **AI assist:** keyword-based suggestions for category, priority and sentiment, draft replies and a FAQ chat
- **Sign-in** with a user ID or Google

## Tech stack

| Layer | Technology |
|---|---|
| Frontend | HTML, CSS, JavaScript, Chart.js |
| API | PHP (PDO) |
| Database | MySQL |
| AI service | Python, Flask |

## Project structure

```
.
├── api/
│   ├── auth.php            # Login and Google sign-in
│   ├── complaints.php      # List, create and update complaints
│   ├── config.php          # Database connection and CORS headers
│   ├── interactions.php    # Votes, comments and seen status
│   └── cacert.pem          # CA certificates for Google token checks
├── ai_service/
│   ├── app.py              # Flask AI service
│   └── requirements.txt    # Python packages
├── index.html              # Frontend
├── database.sql            # Schema and default accounts
└── campuspulse_seed_data.sql   # Sample students, faculty and staff
```

## Getting started

### Requirements

- [XAMPP](https://www.apachefriends.org/) (Apache, MySQL, PHP with cURL enabled)
- Python 3

### Setup

1. Clone or download the repository into XAMPP's `htdocs` folder, named `campuspulse`.
2. Create an empty folder named `uploads` inside it (used for photos). Apache needs write access to it.
3. Start **Apache** and **MySQL** from XAMPP.
4. In phpMyAdmin, import `database.sql`. Importing `campuspulse_seed_data.sql` is optional.
5. Start the AI service:

   ```bash
   pip install -r ai_service/requirements.txt
   python ai_service/app.py
   ```

6. Open <http://localhost/campuspulse/index.html>.

The database settings are in `api/config.php`. The defaults match a fresh XAMPP install (user `root`, empty password).

On macOS, AirPlay Receiver may occupy port 5000. Turn it off if the AI service cannot start.

### Default admin account

| User ID | Password |
|---|---|
| `admin` | `password` |

### Google sign-in (optional)

Create an OAuth Web Client ID in Google Cloud Console, add `http://localhost` as an authorized JavaScript origin, and set the same ID in `index.html` and `api/auth.php`.

## API overview

| Endpoint | Method | Purpose |
|---|---|---|
| `api/auth.php` | POST | Sign in |
| `api/complaints.php` | GET | List complaints |
| `api/complaints.php` | POST | Submit a complaint |
| `api/complaints.php` | PUT | Update status or priority |
| `api/interactions.php` | POST | `vote`, `comment` or `seen` |
| `:5000/api/ai/analyze` | POST | Suggest category, priority and sentiment |
| `:5000/api/ai/draft-reply` | POST | Draft an admin reply |
| `:5000/api/ai/chat` | POST | FAQ chat |

## Limitations

This is a student project meant to run locally. Authentication, authorization and file upload checks are not ready for a public server.

## Team

- Balram Jaiswal ([@jaiswal001](https://github.com/jaiswal001))
- Poner Hossain Piyal ([@quantumpiyal](https://github.com/quantumpiyal))
