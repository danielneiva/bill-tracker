# Bill Tracker

A personal CLI for tracking recurring monthly bills and fetching invoices from Gmail.

---

## Installation (development / with PHP)

**Requirements:** PHP 8.2+, [Composer](https://getcomposer.org)

```bash
git clone <your-repo-url> bill-tracker
cd bill-tracker
composer install
php bill-tracker migrate
```

The SQLite database is created automatically at `database/database.sqlite`.

---

## Standalone binary (no PHP required)

A standalone binary bundles a static PHP runtime directly into the executable —
no PHP installation is needed on the machine that runs it.

### Download a pre-built binary

Push a version tag to trigger the release workflow (see [Building](#building)):

```bash
git tag v1.0.0 && git push origin v1.0.0
```

Binaries for Linux and macOS are attached to the GitHub release.
Download, make executable, and run:

```bash
# Linux x86_64 example
curl -fsSL https://github.com/<your-username>/bill-tracker/releases/latest/download/bill-tracker-linux-x86_64 \
  -o bill-tracker
chmod +x bill-tracker

# First run — initialise the database
./bill-tracker migrate

./bill-tracker bill:list
```

Data is stored in `~/.bill-tracker/` (database, Gmail credentials, and token).

### Build locally

You need PHP 8.3 and Composer on the build machine only.

**Step 1 — build the PHAR:**

```bash
composer install --no-dev --optimize-autoloader
php bill-tracker app:build bill-tracker --build-version=dev
```

**Step 2 — download a static PHP binary** (Linux x86_64 shown; adjust `spc` name for your OS/arch):

| Platform | spc binary name |
|---|---|
| Linux x86_64 | `spc-linux-x86_64` |
| Linux arm64 | `spc-linux-aarch64` |
| macOS Apple Silicon | `spc-macos-aarch64` |
| macOS Intel | `spc-macos-x86_64` |

```bash
curl -fsSL https://dl.static-php.dev/static-php-cli/spc-bin/nightly/spc-linux-x86_64 -o spc
chmod +x spc

./spc download --with-php=8.3 \
  "bcmath,ctype,curl,dom,fileinfo,filter,iconv,json,mbstring,openssl,pdo,pdo_sqlite,simplexml,tokenizer,xml,xmlreader,xmlwriter,zlib"

./spc build \
  "bcmath,ctype,curl,dom,fileinfo,filter,iconv,json,mbstring,openssl,pdo,pdo_sqlite,simplexml,tokenizer,xml,xmlreader,xmlwriter,zlib" \
  --build-cli
```

> The compile step takes 30–60 minutes the first time. Subsequent builds reuse cached sources.

**Step 3 — combine into a single executable:**

```bash
cat buildroot/bin/php builds/bill-tracker > builds/bill-tracker-linux-x86_64
chmod +x builds/bill-tracker-linux-x86_64
```

The resulting binary is fully self-contained — copy it anywhere and run it.

---

## Building

The release workflow at `.github/workflows/release.yml` builds binaries for four
platforms automatically when you push a version tag:

| Binary | Platform |
|---|---|
| `bill-tracker-linux-x86_64` | Linux, 64-bit Intel/AMD |
| `bill-tracker-linux-aarch64` | Linux, ARM64 (Raspberry Pi, AWS Graviton, …) |
| `bill-tracker-macos-aarch64` | macOS, Apple Silicon (M1/M2/M3) |
| `bill-tracker-macos-x86_64` | macOS, Intel |

```bash
git tag v1.2.3
git push origin v1.2.3
```

> The Linux arm64 target (`ubuntu-24.04-arm` runner) requires a GitHub plan that
> supports ARM-hosted runners. Remove that matrix entry if it is not available.

---

## Usage

All commands work the same whether you invoke `php bill-tracker …` (development)
or `./bill-tracker-linux-x86_64 …` (standalone binary).

### `bill:create` — Add a recurring bill

```bash
bill-tracker bill:create [options]
```

| Option | Description |
|---|---|
| `--name=` | Name of the bill (e.g. "Netflix") |
| `--amount=` | Fixed monthly amount; omit for variable bills |
| `--due-day=` | Day of month the bill is due (1–28) |

Any option not provided will be prompted interactively.

```bash
# Fixed-amount bill
bill-tracker bill:create --name=Netflix --amount=15.99 --due-day=15

# Variable-amount bill (amount entered at pay time)
bill-tracker bill:create --name=Electricity --due-day=5
```

---

### `bill:list` — View bills for a month

```bash
bill-tracker bill:list [--month=YYYY-MM]
```

Defaults to the current month. Status is color-coded:
**green** = paid · **yellow** = unpaid · **red** = overdue.

```bash
bill-tracker bill:list
bill-tracker bill:list --month=2026-01
```

---

### `bill:pay` — Mark a bill as paid

```bash
bill-tracker bill:pay [bill] [--amount=] [--notes=]
```

If no `bill` argument is given, an interactive selector lists all unpaid bills for
the current month. Fixed-amount bills pre-fill the amount; variable bills prompt
for the actual amount paid.

```bash
bill-tracker bill:pay                                      # interactive
bill-tracker bill:pay Netflix                              # by name
bill-tracker bill:pay Electricity --amount=73.40 --notes="Invoice #4521"
```

---

### `bill:fetch` — Fetch invoices from Gmail

```bash
bill-tracker bill:fetch [bill]
```

Searches Gmail via IMAP for billing emails matching the selected bill's
`gmail_query`. If no `bill` argument is given, an interactive selector lists
all bills that have a Gmail query configured. The date window is computed
automatically: the most recent `due_date` stored in the database minus 2 days.
Falls back to the last 30 days when no payment records exist yet.

```bash
bill-tracker bill:fetch                 # interactive selector
bill-tracker bill:fetch Netflix         # by name
bill-tracker bill:fetch 3              # by ID
```

---

## Gmail Setup

`bill:fetch` uses Gmail's IMAP server with an **App Password**. No Google Cloud
project or OAuth credentials needed.

### 1. Enable 2-Step Verification

Go to [myaccount.google.com/security](https://myaccount.google.com/security)
and enable **2-Step Verification** if not already enabled.

### 2. Generate an App Password

1. Go to [myaccount.google.com/apppasswords](https://myaccount.google.com/apppasswords)
2. Select **Mail** and your device, then click **Generate**
3. Copy the 16-character password shown

### 3. Configure credentials

Add your credentials to `.env` (or `~/.bill-tracker/.env` for the standalone
binary):

```env
GMAIL_USERNAME=your-email@gmail.com
GMAIL_APP_PASSWORD="xxxx xxxx xxxx xxxx"
```

### 4. Add search queries to your bills

Each bill can have its own Gmail search query — the same syntax you use in
Gmail's search bar. This uses Gmail's `X-GM-RAW` IMAP extension.

```bash
bill-tracker bill:create --name=Netflix --amount=15.99 --due-day=15 \
  --gmail-query="from:info@account.netflix.com"

bill-tracker bill:create --name=Electricity --due-day=5 \
  --gmail-query="from:noreply@copel.com subject:fatura"
```

Some useful Gmail search operators:

| Operator | Example | Effect |
|---|---|---|
| `from:` | `from:billing@netflix.com` | Sender address |
| `subject:` | `subject:invoice` | Subject contains word |
| `label:` | `label:bills` | Has a specific label |
| `(a OR b)` | `subject:(invoice OR receipt)` | Either term |
| `-category:` | `-category:promotions` | Exclude a tab |

### 5. Fetch billing emails

```bash
bill-tracker bill:fetch
```

---

## Testing

```bash
./vendor/bin/pest
```

---

## Data locations

| Mode | Database |
|---|---|
| Development | `database/database.sqlite` |
| Standalone binary | `~/.bill-tracker/database.sqlite` |
