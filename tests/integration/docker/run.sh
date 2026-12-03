#!/usr/bin/env bash
#
# One-shot E2E test harness for AITiny.
#
# Provisions a throwaway Joomla site in Docker (Apache + PHP-FPM + MySQL), installs JCE and the AITiny build
# into it, configures AITiny against LIVE AI providers, and runs the PHPUnit-over-HTTP suite and the Playwright
# browser suite against it. Every run starts from a clean slate and tears the stack down on every exit path.
#
# The AI calls are real and cost money (a few dozen cents per full run). Provider keys are 1Password references in
# .env, resolved with `op read` before anything else happens. A missing or unresolvable value fails the run: the
# live suite never skips a provider.
#
# What it does, in order:
#   1. Resolve the provider settings (1Password) and print the declared not-applicable exemptions.
#   2. Scrub any previous stack, volumes and web root.
#   3. Acquire Joomla (inbox/ or download), check it supports the PHP version under test.
#   4. Bring up the stack on the shared akeeba-e2e/* images, with a throwaway TLS certificate for the HTTPS side of the
#      site (the Flux dummy); install Joomla with its CLI installer and add the certificate to its CA bundle.
#   5. Normalise the site; create the frontend Registered test user.
#   6. Install JCE Core or Pro (downloaded once, cached in inbox/) and the AITiny package built with `phing git`.
#   7. Configure AITiny (baseline settings + the MiniMax provider), install the extras fixture plugin, and seed an
#      article and an image.
#   8. Run the PHPUnit E2E suite, then the Playwright browser suite; write the PHP notices report.
#
# Usage:  ./run.sh [options] [-- <extra phpunit args>]
#   -j, --joomla=VERSION   Override JOOMLA_VERSION for one run (e.g. 6, 5.4, 6.0.3)
#   -p, --php=VERSION      Override PHP_VERSION for one run (e.g. 8.1, 8.5)
#       --matrix           Run every Joomla:PHP pair of the shared matrix (../buildfiles/docker/e2e/matrix),
#                          one full scrub-provision-test-teardown cycle each. Not compatible with
#                          --keep-containers.
#       --filter=PATTERN   Only run PHPUnit tests matching PATTERN
#       --browser-grep=RE  Only run browser tests whose title matches RE (e.g. 'openai / tinymce')
#       --jce=MAJOR        JCE line to install: 2 (default, latest 2.9.99.x) or 3 (latest 3.x)
#       --jce-pro          Install JCE Pro instead of JCE Core (needs AITINY_JCE_PRO_KEY, the download key, in .env)
#       --skip-build       Do not run `phing git`; install the newest package already in release/
#       --keep-containers  Leave the stack running afterwards (re-run tests against it in seconds)
#       --down             Tear everything down and exit
#       --no-tests         Provision the site but run no tests (the stack stays up)
#       --no-browser       Skip the Playwright browser tests
#       --browser-only     Run the Playwright browser tests only
#       --reset-env        Back up .env to .env.bak and recreate it from env.dist
#       --host=HOST        Run everything on HOST over SSH, or "local" (default: see README.md "Remote host")
#       --slot=N           With --down or a repeat run on a remote host: which kept slot
#   -h, --help             Show this help
#
set -euo pipefail

# ---------------------------------------------------------------------------
# Paths
# ---------------------------------------------------------------------------
SCRIPT_DIR="$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)"
SELF_PATH="${SCRIPT_DIR}/$(basename "${BASH_SOURCE[0]}")"
INTEGRATION_DIR="$(cd "${SCRIPT_DIR}/.." && pwd)"
REPO_ROOT="$(cd "${INTEGRATION_DIR}/../.." && pwd)"
RELEASE_DIR="${REPO_ROOT}/release"
INBOX_DIR="${INTEGRATION_DIR}/inbox"
WWW_DIR="${SCRIPT_DIR}/www"
TLS_DIR="${SCRIPT_DIR}/tls"
E2E_IMAGES="${REPO_ROOT}/../buildfiles/docker/e2e/images.sh"
EXEMPTIONS_FILE="${INTEGRATION_DIR}/exemptions.json"

cd "${SCRIPT_DIR}"

# ---------------------------------------------------------------------------
# Pretty logging
# ---------------------------------------------------------------------------
if [ -t 1 ]; then C_B='\033[0;34m'; C_G='\033[0;32m'; C_R='\033[0;31m'; C_Y='\033[0;33m'; C_0='\033[0m'; else C_B=; C_G=; C_R=; C_Y=; C_0=; fi
log()  { printf "${C_B}==>${C_0} %s\n" "$*"; }
ok()   { printf "${C_G}  ok${C_0} %s\n" "$*"; }
warn() { printf "${C_Y}  !!${C_0} %s\n" "$*"; }
die()  { printf "${C_R}ERROR:${C_0} %s\n" "$*" >&2; exit 1; }

# ---------------------------------------------------------------------------
# Provider settings the run needs
# ---------------------------------------------------------------------------
# Every provider value the suites need. See resolve_secrets() below. AITINY_JCE_PRO_KEY joins them with --jce-pro.
REQUIRED_PROVIDER_VARS="
AITINY_MINIMAX_SERVICE AITINY_MINIMAX_ENDPOINT AITINY_MINIMAX_APIKEY AITINY_MINIMAX_MODEL
AITINY_OPENAI_SERVICE AITINY_OPENAI_APIKEY AITINY_OPENAI_MODEL
AITINY_OPENAI_IMAGE_SERVICE AITINY_OPENAI_IMAGE_APIKEY AITINY_OPENAI_IMAGE_MODEL
AITINY_GOOGLE_SERVICE AITINY_GOOGLE_APIKEY AITINY_GOOGLE_MODEL
AITINY_GOOGLE_IMAGE_SERVICE AITINY_GOOGLE_IMAGE_APIKEY AITINY_GOOGLE_IMAGE_MODEL
AITINY_ANTHROPIC_SERVICE AITINY_ANTHROPIC_APIKEY AITINY_ANTHROPIC_MODEL
"

# ---------------------------------------------------------------------------
# Local or remote host. In remote mode everything below runs on that host instead, and e2e_remote exits with its status;
# see "Remote E2E hosts" in ../buildfiles/README.md. This comes before anything which needs Docker or sets a trap.
# ---------------------------------------------------------------------------
E2E_REMOTE_SH="${REPO_ROOT}/../buildfiles/docker/e2e/remote.sh"
# A nested linked worktree has no ../buildfiles of its own: use the one next to the main repository.
[ -f "${E2E_REMOTE_SH}" ] || E2E_REMOTE_SH="$(dirname "$(git -C "${REPO_ROOT}" rev-parse --path-format=absolute --git-common-dir)")/../buildfiles/docker/e2e/remote.sh"
[ -f "${E2E_REMOTE_SH}" ] || die "buildfiles not found. Check out akeeba/buildfiles next to this repository."
. "${E2E_REMOTE_SH}"

E2E_HARNESS_DIR="${SCRIPT_DIR}"
E2E_CONFIG_FILE="${SCRIPT_DIR}/.env"
E2E_PORTS=(HTTP_PORT DB_PORT)
E2E_RESULTS=(tests/browser/report tests/browser/results tests/integration/reports)
E2E_VERSION_FLAGS=("--joomla|-j=" "--php|-p=" "--matrix" "--jce=" "--jce-pro")
E2E_REQUIRE=(phpunit perl shasum openssl)

# Secrets are read on the machine which launches the tests, never on a remote host: the API keys, plus any other
# provider setting given as an op:// reference. The rest only has to be forwarded when set in the environment, where it
# overrides .env.
E2E_SECRETS=()
E2E_ENV=(AITINY_RUN_KNOWN_BUGS)

for name in ${REQUIRED_PROVIDER_VARS}; do
	case "${name}" in
		*_APIKEY) E2E_SECRETS+=("${name}");;
		*)
			value="${!name:-}"
			[ -n "${value}" ] || value="$(e2e_file_value "${E2E_CONFIG_FILE}" "${name}")"

			case "${value}" in
				op://*) E2E_SECRETS+=("${name}");;
				*)      E2E_ENV+=("${name}");;
			esac
			;;
	esac
done
unset name value

# JCE Pro's download key is always declared, so that its line never leaves this machine; it is only read for --jce-pro.
E2E_SECRETS+=(AITINY_JCE_PRO_KEY)
WANTS_JCE_PRO=0
for arg in "$@"; do
	[ "${arg}" != "--" ] || break
	[ "${arg}" != "--jce-pro" ] || WANTS_JCE_PRO=1
done
unset arg

if [ "${WANTS_JCE_PRO}" -eq 1 ]; then
	e2e_remote "${BASH_SOURCE[0]}" "$@"
else
	# e2e_remote reads a declared secret from the environment before .env: this placeholder, for the duration of the
	# call only, stops it asking 1Password for a key the run does not use.
	AITINY_JCE_PRO_KEY=not-needed e2e_remote "${BASH_SOURCE[0]}" "$@"
fi

# ---------------------------------------------------------------------------
# Argument parsing
# ---------------------------------------------------------------------------
JOOMLA_OVERRIDE=""
PHP_OVERRIDE=""
SKIP_BUILD=0
ONLY_DOWN=0
RUN_TESTS=1
RUN_PHPUNIT=1
RUN_BROWSER=1
KEEP_CONTAINERS=0
MATRIX_MODE=0
RESET_ENV=0
BROWSER_GREP=""
JCE_MAJOR=2
JCE_PRO=0
PHPUNIT_ARGS=()

while [ $# -gt 0 ]; do
	case "$1" in
		-j|--joomla)      JOOMLA_OVERRIDE="$2"; shift 2;;
		--joomla=*)       JOOMLA_OVERRIDE="${1#*=}"; shift;;
		-p|--php)         PHP_OVERRIDE="$2"; shift 2;;
		--php=*)          PHP_OVERRIDE="${1#*=}"; shift;;
		--filter)         PHPUNIT_ARGS+=("--filter=$2"); shift 2;;
		--filter=*)       PHPUNIT_ARGS+=("--filter=${1#*=}"); shift;;
		--browser-grep)   BROWSER_GREP="$2"; shift 2;;
		--browser-grep=*) BROWSER_GREP="${1#*=}"; shift;;
		--jce)            JCE_MAJOR="$2"; shift 2;;
		--jce=*)          JCE_MAJOR="${1#*=}"; shift;;
		--jce-pro)        JCE_PRO=1; shift;;
		--skip-build)     SKIP_BUILD=1; shift;;
		--down)           ONLY_DOWN=1; shift;;
		--no-tests)       RUN_TESTS=0; shift;;
		--no-browser)     RUN_BROWSER=0; shift;;
		--browser-only)   RUN_PHPUNIT=0; shift;;
		--keep-containers) KEEP_CONTAINERS=1; shift;;
		--matrix)         MATRIX_MODE=1; shift;;
		--reset-env)      RESET_ENV=1; shift;;
		--host|--slot)    shift 2;;   # read by e2e_remote above
		--host=*|--slot=*) shift;;
		-h|--help)        sed -n '2,/^#   -h, --help/p' "${SELF_PATH}" | sed 's/^# \{0,1\}//'; exit 0;;
		--)               shift; while [ $# -gt 0 ]; do PHPUNIT_ARGS+=("$1"); shift; done;;
		*)                die "Unknown option: $1 (use --help)";;
	esac
done

case "${JCE_MAJOR}" in 2|3) ;; *) die "--jce must be 2 or 3.";; esac

[ "${MATRIX_MODE}" -eq 1 ] && [ "${KEEP_CONTAINERS}" -eq 1 ] \
	&& die "--matrix and --keep-containers are contradictory: the matrix tears down between every pair by design."

# ---------------------------------------------------------------------------
# Tooling
# ---------------------------------------------------------------------------
if docker compose version >/dev/null 2>&1; then
	DC() { docker compose "$@"; }
elif command -v docker-compose >/dev/null 2>&1; then
	DC() { docker-compose "$@"; }
else
	die "Docker Compose is not available. Install Docker Desktop or the compose plugin."
fi
command -v docker >/dev/null 2>&1 || die "Docker is not installed or not on PATH."
command -v phpunit >/dev/null 2>&1 || die "phpunit is not on PATH. Install it globally (composer global require phpunit/phpunit) and put Composer's global bin directory on your PATH."
command -v php >/dev/null 2>&1 || die "php is not on PATH."

# ---------------------------------------------------------------------------
# Environment: .env from env.dist, then the committed matrix (which .env cannot shadow)
# ---------------------------------------------------------------------------
if [ "${RESET_ENV}" -eq 1 ]; then
	[ -f .env ] && cp .env .env.bak && log "Backed up .env to .env.bak"
	cp env.dist .env
	ok ".env reset from env.dist"
fi

[ -f .env ] || { cp env.dist .env; log "Created .env from env.dist -- edit it to point at your 1Password items"; }

# Add any key env.dist gained since this .env was created, without touching the ones already there.
while IFS='=' read -r distkey _; do
	case "${distkey}" in ''|\#*) continue;; esac
	grep -qE "^${distkey}=" .env 2>/dev/null && continue
	# On a remote E2E host the secrets' lines were removed from the copied .env on purpose; their values are in the
	# environment.
	[ "${E2E_AGENT:-}" != "1" ] || case " ${E2E_SECRETS[*]} " in *" ${distkey} "*) continue;; esac
	distline="$(grep -E "^${distkey}=" env.dist | head -1)"
	[ -n "${distline}" ] || continue
	printf '\n%s\n' "${distline}" >> .env
	log "Added missing .env key from env.dist: ${distkey}"
done < env.dist

# Provider settings already resolved in the environment win over .env, so the suite also runs as
#   op run --env-file=tests/integration/docker/.env -- tests/integration/docker/run.sh
# from a shell where `op` works but this script's own `op read` cannot reach the 1Password app.
PRESET_PROVIDER_ENV="$(env | grep -E '^AITINY_[A-Z_]+=' | grep -v '=op://' || true)"

set -a; . ./.env; set +a

while IFS= read -r preset; do
	[ -n "${preset}" ] && export "${preset}"
done <<EOF_PRESET
${PRESET_PROVIDER_ENV}
EOF_PRESET
PRESET_PROVIDER_ENV=""

E2E_MATRIX="${REPO_ROOT}/../buildfiles/docker/e2e/matrix"
[ -f "${E2E_MATRIX}" ] || die "${E2E_MATRIX} not found. Check out akeeba/buildfiles next to this repository."
set -a
. "${E2E_MATRIX}"
if [ -f ./matrix.env ]; then . ./matrix.env; fi
set +a
# On a remote E2E host: this run's own ports, and the secrets the launching machine read, whatever .env or env.dist say.
e2e_apply_overrides
[ -n "${JOOMLA_OVERRIDE}" ] && export JOOMLA_VERSION="${JOOMLA_OVERRIDE}"
[ -n "${PHP_OVERRIDE}" ]    && export PHP_VERSION="${PHP_OVERRIDE}"

: "${JOOMLA_VERSION:?JOOMLA_VERSION is not set}"
: "${PHP_VERSION:?PHP_VERSION is not set}"
: "${APACHE_VERSION:=2.4}"
: "${DB_PREFIX:=test_}"
: "${DB_NAME:=integration}"
: "${DB_ROOT_PASSWORD:=root}"
: "${HTTP_PORT:=8180}"
: "${DB_PORT:=33317}"

php_cli()   { DC exec -T php php "$@"; }
mysql_cli() { DC exec -T db mysql -uroot -p"${DB_ROOT_PASSWORD}" "$@"; }

# ---------------------------------------------------------------------------
# Teardown
# ---------------------------------------------------------------------------
remove_www() {
	if [ -d "${WWW_DIR}" ]; then
		rm -rf "${WWW_DIR}" 2>/dev/null || \
			docker run --rm -v "${SCRIPT_DIR}:/work" alpine:3 rm -rf /work/www || true
	fi
}

scrub() {
	log "Scrubbing existing containers, volumes and web root"
	DC down --volumes --remove-orphans >/dev/null 2>&1 || true
	remove_www
	rm -rf "${TLS_DIR}"
	mkdir -p "${WWW_DIR}"
	ok "Clean slate"
}

STACK_DOWN=0
teardown() {
	log "Bringing the Docker stack down"
	DC down --volumes --remove-orphans >/dev/null 2>&1 || true
	STACK_DOWN=1
	ok "Stack down"
}

# Matrix mode: one line per finished pair, and whether the summary was printed already.
RESULTS=""
SUMMARY_PRINTED=0
print_matrix_summary() {
	SUMMARY_PRINTED=1
	echo
	echo "Matrix results"
	if [ -n "${RESULTS}" ]; then
		printf '%s' "${RESULTS}"
	else
		echo "  (no pair finished)"
	fi
}

FINISHED=0
finish() {
	FINISHED=1
	exit "$1"
}

on_exit() {
	local status=$?

	trap - EXIT INT TERM

	# A fatal error (or Ctrl-C) between pairs must not lose the results of the pairs which did run.
	if [ "${MATRIX_MODE}" -eq 1 ] && [ "${SUMMARY_PRINTED}" -eq 0 ]; then
		print_matrix_summary || true
	fi

	# Bash 3.2 (macOS) hands an EXIT trap $? = 0 after a fatal shell error such as a failed ${VAR:?} check, then
	# exits with the trap's own status. A run which did not end through finish() has failed.
	[ "${status}" -ne 0 ] || [ "${FINISHED}" -eq 1 ] || status=1

	if [ "${KEEP_CONTAINERS}" -eq 1 ] || [ "${RUN_TESTS}" -eq 0 ]; then
		exit "${status}"
	fi

	[ "${STACK_DOWN}" -eq 1 ] || teardown

	if [ "${status}" -eq 0 ]; then
		remove_www
	else
		warn "Left the web root in place for inspection: ${WWW_DIR}"
	fi

	exit "${status}"
}

if [ "${ONLY_DOWN}" -eq 1 ]; then
	scrub
	ok "Everything torn down."
	exit 0
fi

# ---------------------------------------------------------------------------
# Live provider settings (1Password)
# ---------------------------------------------------------------------------
# A value starting with op:// is resolved with `op read`; the resolved value lives only in this process's environment
# (exported to the test runners) and in the throwaway site's database. It is never echoed, written to a file, or put on
# a command line. On a remote E2E host the launching machine has resolved them already, and `op` is never called.
# Nothing below may use `set -x`.

# Not a provider setting, but a secret resolved the same way: JCE Pro's download key, needed only for --jce-pro.
if [ "${JCE_PRO}" -eq 1 ]; then
	REQUIRED_PROVIDER_VARS="${REQUIRED_PROVIDER_VARS} AITINY_JCE_PRO_KEY"
fi

resolve_secrets() {
	log "Resolving the AI provider settings"

	local name value resolved failed="" needs_op=0

	for name in ${REQUIRED_PROVIDER_VARS}; do
		case "${!name:-}" in
			op://*)
				[ "${E2E_AGENT:-}" != "1" ] \
					|| die "${name} was not sent by the launching machine: set it in the .env there. A remote E2E host never reads 1Password."
				needs_op=1
				;;
		esac
	done

	# Without this, `op` launched from some app-hosted shells (e.g. an agent session) cannot see the 1Password app's
	# accounts at all, even though the app integration is on.
	export OP_BIOMETRIC_UNLOCK_ENABLED="${OP_BIOMETRIC_UNLOCK_ENABLED:-true}"

	if [ "${needs_op}" -eq 1 ] && ! command -v op >/dev/null 2>&1; then
		die "The 1Password CLI (op) is not on PATH, and .env holds op:// references. Install it and sign in."
	fi

	# One clear message instead of the same 1Password error once per reference. Service account and Connect
	# setups list no accounts yet still work, so they are let through.
	if [ "${needs_op}" -eq 1 ] && [ -z "${OP_SERVICE_ACCOUNT_TOKEN:-}${OP_CONNECT_HOST:-}" ] \
		&& [ -z "$(op account list 2>/dev/null)" ]; then
		die "The 1Password CLI has no accounts. In the 1Password app, turn on Settings > Developer > Integrate with 1Password CLI (or run 'op account add'), then run 'op whoami' once."
	fi

	local op_err
	op_err="$(mktemp)"

	for name in ${REQUIRED_PROVIDER_VARS}; do
		value="${!name:-}"

		case "${value}" in
			op://*)
				# Its stderr goes to a file so a cancelled or refused prompt can be told from a missing item; it
				# is replayed below. Never the value: op does not print secrets on stderr.
				if resolved="$(op read --no-newline "${value}" 2>"${op_err}")" && [ -n "${resolved}" ]; then
					export "${name}=${resolved}"
				else
					cat "${op_err}" >&2
					# A cancelled prompt or a locked / unauthorised vault fails every following reference the same way
					# and prompts again for each. Stop at the first one.
					if grep -qiE 'cancel|dismiss|authoriz|authoris|unlock|authenticat|not signed in|session expired|biometric|timed out' "${op_err}"; then
						rm -f "${op_err}"
						die "1Password did not authorise reading ${name} (prompt cancelled, vault locked, or not signed in). Unlock 1Password and run again; no further references were tried."
					fi
					failed="${failed} ${name}"
				fi
				;;
			'')
				failed="${failed} ${name}"
				;;
		esac
	done

	resolved=""
	rm -f "${op_err}"

	if [ -n "${failed}" ]; then
		die "These settings are missing or could not be read from 1Password:${failed}. Fix them in ${SCRIPT_DIR}/.env. The live suite does not run with a provider missing."
	fi

	ok "All provider settings resolved"
}

print_exemptions() {
	[ -f "${EXEMPTIONS_FILE}" ] || return 0

	log "Not applicable (declared in tests/integration/exemptions.json, never run):"
	php -r '
		foreach (json_decode(file_get_contents($argv[1]), true) as $provider => $features) {
			foreach ($features as $feature => $reason) {
				printf("     %-10s %-8s %s\n", $provider, $feature, $reason);
			}
		}' "${EXEMPTIONS_FILE}"
}

# ---------------------------------------------------------------------------
# Version helpers
# ---------------------------------------------------------------------------
# The oldest Joomla version this suite can run against: the one AITiny's installer declares.
MIN_JOOMLA_VERSION="$(sed -nE "s/.*\\\$minimumJoomla[[:space:]]*=[[:space:]]*'([0-9.]+)'.*/\1/p" "${REPO_ROOT}/plugins/system/aitiny/aitiny.script.php" | head -1)"
[ -n "${MIN_JOOMLA_VERSION}" ] || die "Could not read \$minimumJoomla from plugins/system/aitiny/aitiny.script.php."

version_lt() {
	[ "$1" = "$2" ] && return 1
	[ "$(printf '%s\n%s\n' "$1" "$2" | sort -V | head -1)" = "$1" ]
}

assert_supported_version() {
	version_lt "$1" "${MIN_JOOMLA_VERSION}" \
		&& die "Joomla $1 is not supported. AITiny's installer requires Joomla ${MIN_JOOMLA_VERSION} or later."
	return 0
}

JOOMLA_PHP_MINIMUM=""
check_php_compatibility() {
	local f="${WWW_DIR}/installation/joomla.php" have="${PHP_VERSION}"

	[ -f "${f}" ] || die "installation/joomla.php is missing from the extracted Joomla package."
	JOOMLA_PHP_MINIMUM="$(grep -oE "JOOMLA_MINIMUM_PHP['\"]?[[:space:]]*,[[:space:]]*['\"][0-9]+\.[0-9]+\.[0-9]+" "${f}" \
		| grep -oE '[0-9]+\.[0-9]+\.[0-9]+' | head -1)"
	[ -n "${JOOMLA_PHP_MINIMUM}" ] || die "Could not determine Joomla's minimum PHP version from ${f}."

	case "${have}" in *.*.*) ;; *) have="${have}.0";; esac

	if version_lt "${have}" "${JOOMLA_PHP_MINIMUM}"; then
		[ "${MATRIX_MODE}" -eq 1 ] && return 1
		die "Joomla ${JOOMLA_RESOLVED} requires PHP >= ${JOOMLA_PHP_MINIMUM}; PHP_VERSION is ${PHP_VERSION}."
	fi

	return 0
}

# ---------------------------------------------------------------------------
# Joomla acquisition, with buildfiles' docker/e2e/joomla/acquire.sh: the wanted release is looked up first; inbox/
# only saves downloading it again.
# ---------------------------------------------------------------------------
JOOMLA_ZIP=""
JOOMLA_RESOLVED=""
acquire_joomla() {
	log "Acquiring Joomla ${JOOMLA_VERSION}"
	local library="${REPO_ROOT}/../buildfiles/docker/e2e/joomla/acquire.sh"
	[ -f "${library}" ] || die "${library} not found. Update the akeeba/buildfiles checkout next to this repository."
	# shellcheck source=/dev/null
	. "${library}"
	joomla_acquire "${JOOMLA_VERSION}" "${INBOX_DIR}"
}

extract_joomla() {
	command -v unzip >/dev/null 2>&1 || die "unzip is required."
	unzip -q -o "${JOOMLA_ZIP}" -d "${WWW_DIR}"
	ok "Joomla ${JOOMLA_RESOLVED} extracted"
}

# ---------------------------------------------------------------------------
# Provisioning
# ---------------------------------------------------------------------------
# The HTTPS side of the site, https://flux-dummy.test/, serves the Flux dummy (fixtures/flux-ai.php): AITiny only talks
# to Flux over HTTPS. Its certificate is self-signed, made afresh on every run, and trusted by nothing but this site.
TLS_HOST="flux-dummy.test"
make_tls_certificate() {
	command -v openssl >/dev/null 2>&1 || die "openssl is not on PATH; it makes the Flux dummy's throwaway certificate."
	mkdir -p "${TLS_DIR}"
	openssl req -x509 -newkey rsa:2048 -nodes -days 7 -subj "/CN=${TLS_HOST}" \
		-addext "subjectAltName=DNS:${TLS_HOST}" \
		-keyout "${TLS_DIR}/dummy.key" -out "${TLS_DIR}/dummy.crt" >/dev/null 2>&1 \
		|| die "Could not make the Flux dummy's TLS certificate."
	chmod 644 "${TLS_DIR}/dummy.key"
}

# AITiny's requests trust only Joomla's own CA bundle (composer/ca-bundle), never the system's: add the certificate to
# it. The site is thrown away after the run.
trust_tls_certificate() {
	local bundle="${WWW_DIR}/libraries/vendor/composer/ca-bundle/res/cacert.pem"
	[ -f "${bundle}" ] || die "Joomla's CA bundle is not at ${bundle#"${WWW_DIR}/"}; the Flux dummy cannot be trusted."
	{ echo; echo "AITiny E2E Flux dummy (${TLS_HOST})"; cat "${TLS_DIR}/dummy.crt"; } >> "${bundle}"
	ok "Joomla trusts the Flux dummy's certificate"
}

bring_up_stack() {
	log "Starting the stack (PHP ${PHP_VERSION}, Apache ${APACHE_VERSION}, MySQL ${MYSQL_VERSION:-8.2})"
	[ -x "${E2E_IMAGES}" ] || die "${E2E_IMAGES} not found. Check out akeeba/buildfiles next to this repository."
	"${E2E_IMAGES}" ensure php "${PHP_VERSION}"
	"${E2E_IMAGES}" ensure web "${APACHE_VERSION}"

	STACK_DOWN=0
	DC up -d

	local tries=0
	until mysql_cli -e "SELECT 1;" >/dev/null 2>&1; do
		tries=$((tries + 1))
		[ "${tries}" -gt 60 ] && die "MySQL did not become ready in time."
		sleep 2
	done
	ok "Stack is up"
}

install_joomla() {
	log "Installing Joomla via installation/joomla.php"
	local -a opts=(
		installation/joomla.php install
		--site-name "${SITE_NAME}"
		--admin-user "${ADMIN_NAME}"
		--admin-username "${ADMIN_USERNAME}"
		--admin-password "Integr8tion-Test-Passw0rd"
		--admin-email "${ADMIN_EMAIL}"
		--db-type mysqli
		--db-host db
		--db-user "${DB_USER}"
		--db-pass "${DB_PASSWORD}"
		--db-name "${DB_NAME}"
		--db-prefix "${DB_PREFIX}"
		--db-encryption 0
		--public-folder ""
	)
	php_cli "${opts[@]}" || die "Joomla CLI installation failed."
	rm -rf "${WWW_DIR}/installation"
	ok "Joomla installed"
}

normalise_site() {
	log "Normalising the site"
	local users="${DB_PREFIX}users" map="${DB_PREFIX}user_usergroup_map" ext="${DB_PREFIX}extensions"

	mysql_cli "${DB_NAME}" <<SQL || die "Site normalisation SQL failed."
SET @oldid := (SELECT id FROM \`${users}\` WHERE username = '${ADMIN_USERNAME}' ORDER BY id ASC LIMIT 1);
UPDATE \`${map}\`   SET user_id = 1234 WHERE user_id = @oldid;
UPDATE \`${users}\` SET id = 1234 WHERE id = @oldid;
ALTER TABLE \`${users}\` AUTO_INCREMENT = 1235;
UPDATE \`${ext}\` SET enabled = 0 WHERE element = 'debug';
UPDATE \`${ext}\` SET params = JSON_SET(COALESCE(NULLIF(params, ''), '{}'), '\$.allowTourAutoStart', 0) WHERE element = 'com_guidedtours';
SQL

	php_cli cli/joomla.php user:reset-password --username "${ADMIN_USERNAME}" --password "${ADMIN_PASSWORD}" \
		|| die "Could not set the Super User's password."
	php_cli cli/joomla.php user:add --username "${FRONTEND_USERNAME}" --name "${FRONTEND_NAME}" \
		--password "${FRONTEND_PASSWORD}" --email "${FRONTEND_EMAIL}" --usergroup "Registered" \
		|| die "Could not create the frontend test user."
	ok "Super User ${ADMIN_USERNAME} (id 1234) and Registered user ${FRONTEND_USERNAME} ready"
}

extension_count() {
	mysql_cli -N "${DB_NAME}" -e "SELECT COUNT(*) FROM \`${DB_PREFIX}extensions\` WHERE $1" | tr -d '\r'
}

# JCE, downloaded once per edition and major version and cached in inbox/ (delete inbox/pkg_jce_<major>.zip or
# inbox/pkg_jce_pro_<major>.zip to pick up a newer release). The default is JCE Core 2.9.99.x; --jce=3 installs JCE 3,
# --jce-pro JCE Pro. Both lines run the same editor (JCE 3's "Ibis" is JCE 2's TinyMCE 3 fork, renamed, and still
# answers to window.tinymce), so AITiny's JCE integration is the same for both.
JCE_SITE='https://www.joomlacontenteditor.net'
# JCE Pro's own update feed: every current Pro release, each with its download URL and SHA-256.
JCE_PRO_FEED='https://cdn.joomlacontenteditor.net/updates/xml/editor/pkg_jce_pro.xml'

jce_download_id() {
	local page slug

	page="$(curl -fsSL -A 'AITiny-E2E' "${JCE_SITE}/downloads/editor/core")" || return 1

	if [ "${JCE_MAJOR}" = "3" ]; then
		# The newest Core release is the download link in the "core" category (catid 130).
		printf '%s' "${page}" | grep -oE 'task=release\.download&(amp;)+catid=130:core&(amp;)+id=[0-9]+' \
			| head -1 | grep -oE '[0-9]+$'
		return
	fi

	# The newest 2.9.99.x release has the highest jce-29-99-N page; its own download link carries no catid.
	slug="$(printf '%s' "${page}" | grep -oE '/downloads/editor/core/jce-29-99-[0-9]+' | sort -uV | tail -1)"
	[ -n "${slug}" ] || return 1
	curl -fsSL -A 'AITiny-E2E' "${JCE_SITE}${slug}" \
		| grep -oE 'task=release\.download&(amp;)+id=[0-9]+' | head -1 | grep -oE '[0-9]+$'
}

# Prints the download URL and SHA-256 of the newest JCE Pro release of the JCE_MAJOR line, one per line.
jce_pro_release() {
	local feed line

	feed="$(curl -fsSL -A 'AITiny-E2E' "${JCE_PRO_FEED}")" || return 1
	[ "${JCE_MAJOR}" = "3" ] && line='3\.' || line='2\.9\.99\.'

	# The feed lists the newest release of each line first.
	printf '%s' "${feed}" | JCE_LINE="${line}" perl -0777 -ne '
		for (split m{</update>}) {
			next unless /<version>$ENV{JCE_LINE}/;
			next unless /<downloadurl[^>]*><!\[CDATA\[([^\]]+)\]\]>/;
			my $url = $1;
			next unless /<sha256>([0-9a-f]{64})<\/sha256>/;
			print "$url\n$1\n";
			last;
		}'
}

# The download key is a secret: it reaches curl through its standard input, never its command line.
download_jce_pro() {
	local zip="$1" release url sha

	release="$(jce_pro_release || true)"
	url="$(printf '%s\n' "${release}" | sed -n 1p)"
	sha="$(printf '%s\n' "${release}" | sed -n 2p)"
	[ -n "${url}" ] && [ -n "${sha}" ] \
		|| die "Could not find the JCE Pro ${JCE_MAJOR}.x release in ${JCE_PRO_FEED}. Download it by hand and save it as ${zip}."

	printf 'url = "%s&key=%s"\n' "${url}" "${AITINY_JCE_PRO_KEY}" \
		| curl -fsSL -A 'AITiny-E2E' -o "${zip}.part" -K - \
		|| { rm -f "${zip}.part"; die "Could not download JCE Pro. Check AITINY_JCE_PRO_KEY, or download it by hand and save it as ${zip}."; }

	[ "$(shasum -a 256 "${zip}.part" | cut -d' ' -f1)" = "${sha}" ] \
		|| { rm -f "${zip}.part"; die "The JCE Pro download does not match the SHA-256 in JCE's update feed (wrong download key?)."; }
}

install_jce() {
	local edition='Core' suffix=''
	[ "${JCE_PRO}" -eq 1 ] && { edition='Pro'; suffix='_pro'; }
	local zip="${INBOX_DIR}/pkg_jce${suffix}_${JCE_MAJOR}.zip"

	if [ ! -f "${zip}" ] && [ "${JCE_PRO}" -eq 1 ]; then
		log "Downloading the latest JCE Pro ${JCE_MAJOR}.x release"
		download_jce_pro "${zip}"
		unzip -l "${zip}.part" 2>/dev/null | grep -q 'pkg_jce.xml' \
			|| { rm -f "${zip}.part"; die "The JCE download is not a JCE package. Download it by hand and save it as ${zip}."; }
		mv "${zip}.part" "${zip}"
	fi

	if [ ! -f "${zip}" ]; then
		log "Downloading the latest JCE ${JCE_MAJOR}.x Core release"
		local id
		id="$(jce_download_id || true)"
		[ -n "${id}" ] || die "Could not find the JCE Core download link. Download it by hand and save it as ${zip}."
		curl -fsSL -A 'AITiny-E2E' -o "${zip}.part" "${JCE_SITE}/downloads/editor/core?task=release.download&id=${id}" \
			|| { rm -f "${zip}.part"; die "Could not download JCE Core. Download it by hand and save it as ${zip}."; }
		unzip -l "${zip}.part" 2>/dev/null | grep -q 'pkg_jce.xml' \
			|| { rm -f "${zip}.part"; die "The JCE download is not a JCE package. Download it by hand and save it as ${zip}."; }
		mv "${zip}.part" "${zip}"
	fi

	log "Installing JCE ${edition} $(unzip -p "${zip}" pkg_jce.xml | sed -nE 's#.*<version>([0-9.]+)</version>.*#\1#p' | head -1)"
	cp "${zip}" "${WWW_DIR}/e2e-jce.zip"
	php_cli cli/joomla.php extension:install --path=/var/www/html/e2e-jce.zip \
		|| { rm -f "${WWW_DIR}/e2e-jce.zip"; die "JCE installation failed."; }
	rm -f "${WWW_DIR}/e2e-jce.zip"

	[ "$(extension_count "element = 'com_jce' AND enabled = 1")" = "1" ] || die "JCE's component is not installed."
	[ "$(extension_count "type = 'plugin' AND folder = 'editors' AND element = 'jce' AND enabled = 1")" = "1" ] \
		|| die "JCE's editor plugin is not installed and enabled."
	if [ "${JCE_PRO}" -eq 1 ]; then
		[ "$(extension_count "type = 'plugin' AND folder = 'system' AND element = 'jcepro' AND enabled = 1")" = "1" ] \
			|| die "JCE Pro's system plugin is not installed and enabled."
	fi
	ok "JCE ${edition} installed"
}

build_aitiny() {
	if [ "${SKIP_BUILD}" -eq 1 ]; then
		warn "Skipping the build (--skip-build); using the newest package in release/"
		return 0
	fi
	command -v phing >/dev/null 2>&1 || die "phing is not on PATH. Use --skip-build to reuse an existing package."
	log "Building AITiny with 'phing git'"
	( cd "${REPO_ROOT}" && phing git ) || die "phing git failed."
	ok "AITiny built"
}

install_aitiny() {
	local pkg
	pkg="$(ls -t "${RELEASE_DIR}"/plg_system_aitiny-*.zip 2>/dev/null | head -1 || true)"
	[ -n "${pkg}" ] || die "No plg_system_aitiny-*.zip in ${RELEASE_DIR}. Build first (drop --skip-build)."

	log "Installing $(basename "${pkg}")"
	cp "${pkg}" "${WWW_DIR}/e2e-aitiny.zip"
	php_cli cli/joomla.php extension:install --path=/var/www/html/e2e-aitiny.zip \
		|| { rm -f "${WWW_DIR}/e2e-aitiny.zip"; die "AITiny installation failed."; }
	rm -f "${WWW_DIR}/e2e-aitiny.zip"

	local where="type = 'plugin' AND folder = 'system' AND element = 'aitiny'"
	[ "$(extension_count "${where}")" = "1" ] || die "The installer did not install AITiny (no #__extensions row)."
	mysql_cli "${DB_NAME}" -e "UPDATE \`${DB_PREFIX}extensions\` SET enabled = 1 WHERE ${where}"
	ok "AITiny installed and enabled"
}

# A stand-in third-party extension which publishes extras for AITiny (gh-30); see fixtures/plg_system_aitinye2eextras.
install_extras_fixture() {
	log "Installing the extras fixture plugin"
	command -v zip >/dev/null 2>&1 || die "zip is required."
	rm -f "${WWW_DIR}/e2e-extras-fixture.zip"
	( cd "${SCRIPT_DIR}/fixtures/plg_system_aitinye2eextras" && zip -qr "${WWW_DIR}/e2e-extras-fixture.zip" . ) \
		|| die "Could not package the extras fixture plugin."
	php_cli cli/joomla.php extension:install --path=/var/www/html/e2e-extras-fixture.zip \
		|| { rm -f "${WWW_DIR}/e2e-extras-fixture.zip"; die "The extras fixture plugin installation failed."; }
	rm -f "${WWW_DIR}/e2e-extras-fixture.zip"

	local where="type = 'plugin' AND folder = 'system' AND element = 'aitinye2eextras'"
	[ "$(extension_count "${where}")" = "1" ] || die "The extras fixture plugin was not installed."
	mysql_cli "${DB_NAME}" -e "UPDATE \`${DB_PREFIX}extensions\` SET enabled = 1 WHERE ${where}"
	ok "Extras fixture plugin installed and enabled"
}

# Writes the provider's settings into the plugin. The JSON travels over STDIN only (see scripts/merge-params.php).
use_provider() {
	local provider="$1"
	php -r '
		$p = strtoupper($argv[1]);
		$v = fn($k) => getenv("AITINY_{$p}_{$k}") ?: "";
		$params = ["service" => $v("SERVICE"), "endpoint" => $v("ENDPOINT"), "apikey" => $v("APIKEY"), "model" => $v("MODEL")];
		if ($v("IMAGE_SERVICE") !== "") {
			$params += ["image_service" => $v("IMAGE_SERVICE"), "image_apikey" => $v("IMAGE_APIKEY"), "image_model" => $v("IMAGE_MODEL")];
		}
		echo json_encode($params);' "${provider}" \
		| DC exec -T php php /opt/e2e/merge-params.php \
		|| die "Could not apply the ${provider} provider settings."
}

configure_aitiny() {
	log "Configuring AITiny (baseline settings, custom tool, MiniMax provider)"
	php "${SCRIPT_DIR}/scripts/baseline-params.php" | DC exec -T php php /opt/e2e/merge-params.php \
		|| die "Could not write the baseline AITiny settings."
	use_provider minimax
	ok "AITiny configured"
}

AITINY_E2E_ARTICLE_ID=""
AITINY_E2E_IMAGE="images/aitiny-e2e/sample.png"
seed_content() {
	log "Seeding a test article and image"

	mkdir -p "${WWW_DIR}/images/aitiny-e2e"
	cp "${SCRIPT_DIR}/fixtures/sample.png" "${WWW_DIR}/${AITINY_E2E_IMAGE}"

	local content="${DB_PREFIX}content" assoc="${DB_PREFIX}workflow_associations"
	AITINY_E2E_ARTICLE_ID="$(mysql_cli -N "${DB_NAME}" <<SQL | tr -d '\r' | tail -1
INSERT INTO \`${content}\`
	(title, alias, introtext, \`fulltext\`, state, catid, created, created_by, modified, modified_by, publish_up,
	 images, urls, attribs, metakey, metadesc, metadata, access, language, version, ordering, hits, featured, note)
VALUES
	('AITiny E2E article', 'aitiny-e2e-article',
	 '<p>The lighthouse keeper climbed the spiral stairs every evening to light the lamp for passing ships.</p>', '',
	 1, 2, NOW(), 1234, NOW(), 1234, NOW(), '{}', '{}', '{}', '', '', '{}', 1, '*', 1, 0, 0, 0, '');
SET @id := LAST_INSERT_ID();
INSERT INTO \`${assoc}\` (item_id, stage_id, extension) VALUES (@id, 1, 'com_content');
SELECT @id;
SQL
)"
	case "${AITINY_E2E_ARTICLE_ID}" in ''|*[!0-9]*) die "Could not seed the test article.";; esac
	ok "Article #${AITINY_E2E_ARTICLE_ID} and ${AITINY_E2E_IMAGE} ready"
}

write_e2e_config() {
	cat > "${INTEGRATION_DIR}/config.php" <<PHP
<?php
/**
 * GENERATED by tests/integration/docker/run.sh on every provisioning run. Git-ignored; see config.dist.php.
 * Holds no secrets: the AI provider settings reach the tests through the environment only.
 */

\$testConfiguration = [
	'site'      => [
		'url'  => 'http://localhost:${HTTP_PORT}',
		'root' => __DIR__ . '/docker/www',
	],
	'docker'    => __DIR__ . '/docker',
	'db'        => [
		'name'     => '${DB_NAME}',
		'prefix'   => '${DB_PREFIX}',
		'rootPass' => '${DB_ROOT_PASSWORD}',
	],
	'admin'     => ['username' => '${ADMIN_USERNAME}', 'password' => '${ADMIN_PASSWORD}'],
	'frontend'  => ['username' => '${FRONTEND_USERNAME}', 'password' => '${FRONTEND_PASSWORD}'],
	'articleId' => ${AITINY_E2E_ARTICLE_ID},
	'image'     => '${AITINY_E2E_IMAGE}',
	'joomla'    => '${JOOMLA_RESOLVED}',
];
PHP
}

# ---------------------------------------------------------------------------
# Test runners
# ---------------------------------------------------------------------------
export_test_environment() {
	export AKEEBA_E2E_BASE_URL="http://localhost:${HTTP_PORT}"
	export AKEEBA_E2E_ADMIN_USER="${ADMIN_USERNAME}"
	export AKEEBA_E2E_ADMIN_PASSWORD="${ADMIN_PASSWORD}"
	export AKEEBA_E2E_FRONTEND_USER="${FRONTEND_USERNAME}"
	export AKEEBA_E2E_FRONTEND_PASSWORD="${FRONTEND_PASSWORD}"
	export AKEEBA_E2E_WWW="${WWW_DIR}"
	export AITINY_E2E_ARTICLE_ID AITINY_E2E_IMAGE
	export AITINY_E2E_JCE_MAJOR="${JCE_MAJOR}"
	export AITINY_E2E_JCE_PRO="${JCE_PRO}"
	export AITINY_E2E_DOCKER_DIR="${SCRIPT_DIR}"
	export AITINY_E2E_DB_NAME="${DB_NAME}" AITINY_E2E_DB_PREFIX="${DB_PREFIX}" AITINY_E2E_DB_ROOT_PASSWORD="${DB_ROOT_PASSWORD}"
}

PHPUNIT_SUMMARY=""
run_phpunit() {
	local log status
	log="$(mktemp)"

	set +e
	if [ "${#PHPUNIT_ARGS[@]}" -gt 0 ]; then
		phpunit -c "${REPO_ROOT}/phpunit-integration.xml" "${PHPUNIT_ARGS[@]}" 2>&1 | tee "${log}"
	else
		phpunit -c "${REPO_ROOT}/phpunit-integration.xml" 2>&1 | tee "${log}"
	fi
	status=${PIPESTATUS[0]}
	set -e

	PHPUNIT_SUMMARY="$(grep -E '^(OK \(|Tests:)' "${log}" | tail -1 || true)"
	rm -f "${log}"

	return "${status}"
}

run_browser_tests() {
	local launcher="${REPO_ROOT}/../buildfiles/playwright/run.mjs"

	command -v node >/dev/null 2>&1 || { warn "node is not on PATH; cannot run the browser tests (use --no-browser)"; return 1; }
	[ -f "${launcher}" ] || { warn "No Playwright launcher at ../buildfiles/playwright/run.mjs (use --no-browser)"; return 1; }
	[ -f "${REPO_ROOT}/tests/browser/playwright.config.mjs" ] || { warn "No browser tests yet (tests/browser)."; return 0; }

	log "Running the browser test suite (Playwright)"
	node "${launcher}" install || return 1

	if [ -n "${BROWSER_GREP}" ]; then
		( cd "${REPO_ROOT}/tests/browser" && node "${launcher}" test --grep "${BROWSER_GREP}" )
	else
		( cd "${REPO_ROOT}/tests/browser" && node "${launcher}" test )
	fi
}

report_php_notices() {
	php "${SCRIPT_DIR}/notices-report.php" "${WWW_DIR}" || { warn "Could not build the PHP notices report"; return 0; }
	mkdir -p "${INTEGRATION_DIR}/reports"
	cp "${WWW_DIR}/akeeba-e2e-notices-report.md" \
		"${INTEGRATION_DIR}/reports/notices-joomla-${JOOMLA_RESOLVED:-${JOOMLA_VERSION}}-php-${PHP_VERSION}.md"
}

run_tests() {
	[ "${RUN_TESTS}" -eq 1 ] || { warn "Skipping tests (--no-tests). Site is up at http://localhost:${HTTP_PORT}"; return 0; }

	local status=0 tries=0

	# Prove the notice collector is alive, so "0 notices" in the report means zero and not "not collecting".
	rm -f "${WWW_DIR}/akeeba-e2e-notices.jsonl"
	printf '<?php @trigger_error("akeeba-e2e-probe", E_USER_DEPRECATED);\n' > "${WWW_DIR}/akeeba-e2e-probe.php"
	curl -fsS -o /dev/null "http://localhost:${HTTP_PORT}/akeeba-e2e-probe.php" || true
	rm -f "${WWW_DIR}/akeeba-e2e-probe.php"
	until grep -qs 'akeeba-e2e-probe' "${WWW_DIR}/akeeba-e2e-notices.jsonl" || [ "${tries}" -ge 10 ]; do tries=$((tries + 1)); sleep 1; done
	grep -qs 'akeeba-e2e-probe' "${WWW_DIR}/akeeba-e2e-notices.jsonl" \
		|| warn "The PHP notice collector is NOT recording; the notices report will be empty and meaningless."
	rm -f "${WWW_DIR}/akeeba-e2e-notices.jsonl" "${WWW_DIR}/akeeba-e2e-notices-report.md"

	print_exemptions

	if [ "${RUN_PHPUNIT}" -eq 1 ]; then
		log "Running the PHPUnit E2E suite"
		run_phpunit || status=$?
	fi

	if [ "${RUN_BROWSER}" -eq 1 ]; then
		run_browser_tests || status=$?
	fi

	report_php_notices

	return "${status}"
}

# ---------------------------------------------------------------------------
# One scrub -> provision -> test -> teardown cycle. Returns 0 PASS, 1 FAIL, 2 SKIP (incompatible pair).
# ---------------------------------------------------------------------------
run_one_pair() {
	export JOOMLA_VERSION="$1"
	export PHP_VERSION="$2"

	log "AITiny E2E harness -- Joomla ${JOOMLA_VERSION}, PHP ${PHP_VERSION}"
	scrub
	acquire_joomla
	assert_supported_version "${JOOMLA_RESOLVED}"
	extract_joomla

	if ! check_php_compatibility; then
		warn "SKIP: Joomla ${JOOMLA_RESOLVED} requires PHP >= ${JOOMLA_PHP_MINIMUM}; PHP_VERSION is ${PHP_VERSION}."
		teardown
		return 2
	fi

	make_tls_certificate
	bring_up_stack
	install_joomla
	trust_tls_certificate
	normalise_site
	install_jce
	build_aitiny
	install_aitiny
	install_extras_fixture
	configure_aitiny
	seed_content
	write_e2e_config
	export_test_environment

	local status=0
	run_tests || status=$?

	if [ "${MATRIX_MODE}" -eq 1 ]; then
		teardown
	elif [ "${KEEP_CONTAINERS}" -eq 1 ] || [ "${RUN_TESTS}" -eq 0 ]; then
		ok "Done. The site remains up at http://localhost:${HTTP_PORT}. Tear it down with: ${SELF_PATH} --down"
	else
		teardown
	fi

	return "${status}"
}

# ---------------------------------------------------------------------------
# Main
# ---------------------------------------------------------------------------
resolve_secrets

trap on_exit EXIT
trap 'exit 130' INT
trap 'exit 143' TERM

if [ "${MATRIX_MODE}" -eq 1 ]; then
	FAILED=0

	for pair in ${JOOMLA_MATRIX}; do
		case "${pair}" in *:*) ;; *) die "Malformed JOOMLA_MATRIX entry '${pair}'. Expected JOOMLA:PHP.";; esac
	done

	pair_state="$(mktemp)"

	for pair in ${JOOMLA_MATRIX}; do
		# Each pair runs in its own subshell, started with errexit on and NOT as the operand of ||, && or if:
		# in those contexts bash ignores `set -e` for everything inside, so a failed provisioning step would be
		# swallowed. A step failing, or a die, ends this pair only; the EXIT trap tears its stack down and records
		# what the summary needs (the subshell cannot set the parent's variables).
		: > "${pair_state}"
		pair_status=0
		set +e
		(
			set -e
			PAIR_OK=0
			trap 'rc=$?
				[ "${rc}" -ne 0 ] || [ "${PAIR_OK}" -eq 1 ] || rc=1
				printf "%s\n%s\n" "${JOOMLA_RESOLVED:-${pair%%:*}}" "${PHPUNIT_SUMMARY}" > "${pair_state}"
				[ "${STACK_DOWN}" -eq 1 ] || teardown
				exit "${rc}"' EXIT
			trap 'exit 130' INT
			trap 'exit 143' TERM
			PHPUNIT_SUMMARY=""
			run_one_pair "${pair%%:*}" "${pair##*:}"
			PAIR_OK=1
		)
		pair_status=$?
		set -e

		case "${pair_status}" in
			0) verdict=PASS;;
			2) verdict=SKIP;;
			*) verdict=FAIL; FAILED=1;;
		esac

		pair_joomla=""
		pair_summary=""
		{ IFS= read -r pair_joomla; IFS= read -r pair_summary; } < "${pair_state}" || true

		RESULTS="${RESULTS}$(printf '  Joomla %-10s PHP %-6s %s  %s' "${pair_joomla:-${pair%%:*}}" "${pair##*:}" "${verdict}" "${pair_summary}")
"
		# Ctrl-C ended the pair: stop the matrix too (the summary is printed on the way out).
		[ "${pair_status}" -ne 130 ] && [ "${pair_status}" -ne 143 ] || { FAILED=1; break; }
	done

	rm -f "${pair_state}"
	print_matrix_summary

	finish "${FAILED}"
fi

run_one_pair "${JOOMLA_VERSION}" "${PHP_VERSION}"
finish $?
