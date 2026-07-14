#!/usr/bin/env bash
# ============================================================
# install.sh — Gurupedia Auto Installer (Offline)
# Platform Portal Rapor Digital Madrasah (RDM)
#
# Jalankan: sudo bash install.sh
# ============================================================

set -e

# ==========================================
# WARNA & DEKORASI TERMINAL
# ==========================================
RED='\033[0;31m'
GREEN='\033[0;32m'
YELLOW='\033[1;33m'
BLUE='\033[0;34m'
CYAN='\033[0;36m'
BOLD='\033[1m'
NC='\033[0m' # No Color

banner() {
  echo ""
  echo -e "${GREEN}╔══════════════════════════════════════════════╗${NC}"
  echo -e "${GREEN}║                                              ║${NC}"
  echo -e "${GREEN}║   ${BOLD}📚 GURUPEDIA INSTALLER${NC}${GREEN}                      ║${NC}"
  echo -e "${GREEN}║   Portal Rapor Digital Madrasah              ║${NC}"
  echo -e "${GREEN}║                                              ║${NC}"
  echo -e "${GREEN}╚══════════════════════════════════════════════╝${NC}"
  echo ""
}

info()    { echo -e "${CYAN}[INFO]${NC} $1"; }
success() { echo -e "${GREEN}[✓]${NC} $1"; }
warning() { echo -e "${YELLOW}[!]${NC} $1"; }
error()   { echo -e "${RED}[✗]${NC} $1"; }
step()    { echo -e "\n${BLUE}━━━ STEP $1: $2 ━━━${NC}"; }

# ==========================================
# CEK ROOT
# ==========================================
if [ "$EUID" -ne 0 ]; then
  error "Script ini harus dijalankan sebagai root!"
  echo "  Gunakan: sudo bash install.sh"
  exit 1
fi

banner

# ==========================================
# DETEKSI OS
# ==========================================
if [ -f /etc/os-release ]; then
  . /etc/os-release
  OS_NAME=$ID
  OS_VERSION=$VERSION_ID
else
  error "Sistem operasi tidak didukung. Gunakan Ubuntu atau Debian."
  exit 1
fi

info "Terdeteksi: ${BOLD}$PRETTY_NAME${NC}"

if [[ "$OS_NAME" != "ubuntu" && "$OS_NAME" != "debian" ]]; then
  error "OS tidak didukung. Hanya mendukung Ubuntu dan Debian."
  exit 1
fi

# ==========================================
# KONFIGURASI
# ==========================================
INSTALL_DIR="/var/www/html/gurupedia"
SCRIPT_DIR="$(cd "$(dirname "$0")" && pwd)"
APP_DIR="$SCRIPT_DIR/gurupedia"  # Folder aplikasi dalam paket installer
IONCUBE_DIR="$SCRIPT_DIR/ioncube"

# Kredensial default DB Manager
DB_MGR_USER="db_manager"
DB_MGR_PASS=""
MYSQL_ROOT_PASS=""

# ==========================================
# TANYA KONFIGURASI
# ==========================================
echo ""
echo -e "${BOLD}📝 KONFIGURASI INSTALASI${NC}"
echo "───────────────────────────────────"

# Domain
read -p "Domain/IP server (contoh: gurupedia.online): " DOMAIN
DOMAIN=${DOMAIN:-localhost}

# MySQL root password
read -sp "Password MySQL root (kosong jika belum diset): " MYSQL_ROOT_PASS
echo ""

# DB Manager password
read -sp "Password untuk user 'db_manager' MySQL (min 8 karakter): " DB_MGR_PASS
echo ""
if [ ${#DB_MGR_PASS} -lt 8 ]; then
  error "Password terlalu pendek! Minimum 8 karakter."
  exit 1
fi

# Install directory
read -p "Direktori instalasi [$INSTALL_DIR]: " CUSTOM_DIR
INSTALL_DIR=${CUSTOM_DIR:-$INSTALL_DIR}

echo ""
info "Domain      : $DOMAIN"
info "Install Dir : $INSTALL_DIR"
info "DB Manager  : $DB_MGR_USER"
echo ""
read -p "Lanjutkan instalasi? (y/n): " CONFIRM
if [[ "$CONFIRM" != "y" && "$CONFIRM" != "Y" ]]; then
  warning "Instalasi dibatalkan."
  exit 0
fi

# ==========================================
# STEP 1: UPDATE SISTEM & INSTALL DEPENDENSI
# ==========================================
step "1/7" "Update Sistem & Install Dependensi Dasar"

apt-get update -qq
apt-get install -y -qq software-properties-common curl wget unzip zip gnupg2 ca-certificates lsb-release > /dev/null 2>&1
success "Dependensi dasar terinstall"

# ==========================================
# STEP 2: INSTALL APACHE2
# ==========================================
step "2/7" "Install Apache2"

if ! dpkg -l | grep -q apache2; then
  apt-get install -y -qq apache2 > /dev/null 2>&1
  success "Apache2 terinstall"
else
  success "Apache2 sudah terinstall (skip)"
fi

a2enmod rewrite > /dev/null 2>&1
success "Module rewrite diaktifkan"

# ==========================================
# STEP 3: INSTALL PHP 7.2
# ==========================================
step "3/7" "Install PHP 7.2 + Ekstensi"

# Cek apakah PHP 7.2 sudah ada
if php7.2 -v > /dev/null 2>&1; then
  success "PHP 7.2 sudah terinstall (skip)"
else
  info "Menambahkan repository ondrej/php..."
  add-apt-repository -y ppa:ondrej/php > /dev/null 2>&1 || {
    warning "PPA gagal ditambahkan, mencoba cara manual..."
    echo "deb https://ppa.launchpadcontent.net/ondrej/php/ubuntu $(lsb_release -cs) main" > /etc/apt/sources.list.d/ondrej-php.list
    apt-key adv --keyserver keyserver.ubuntu.com --recv-keys 4F4EA0AAE5267A6C > /dev/null 2>&1
  }
  apt-get update -qq
  
  apt-get install -y -qq \
    php7.2 \
    php7.2-cli \
    php7.2-mysql \
    php7.2-curl \
    php7.2-zip \
    php7.2-json \
    php7.2-mbstring \
    php7.2-xml \
    php7.2-gd \
    libapache2-mod-php7.2 > /dev/null 2>&1
    
  success "PHP 7.2 + ekstensi terinstall"
fi

# Set PHP 7.2 sebagai default
update-alternatives --set php /usr/bin/php7.2 > /dev/null 2>&1 || true
a2dismod php8.* > /dev/null 2>&1 || true
a2enmod php7.2 > /dev/null 2>&1 || true
success "PHP 7.2 diaktifkan sebagai default"

# ==========================================
# STEP 4: INSTALL IONCUBE LOADER
# ==========================================
step "4/7" "Install Ioncube Loader"

PHP_EXT_DIR=$(php7.2 -r "echo ini_get('extension_dir');")
IONCUBE_FILE="ioncube_loader_lin_7.2.so"

if php7.2 -m 2>/dev/null | grep -qi "ionCube"; then
  success "Ioncube Loader sudah terinstall (skip)"
else
  # Cek file loader lokal (offline)
  if [ -f "$IONCUBE_DIR/$IONCUBE_FILE" ]; then
    info "Menggunakan Ioncube Loader dari paket lokal..."
    cp "$IONCUBE_DIR/$IONCUBE_FILE" "$PHP_EXT_DIR/"
  else
    info "Mengunduh Ioncube Loader..."
    cd /tmp
    wget -q https://downloads.ioncube.com/loader_downloads/ioncube_loaders_lin_x86-64.tar.gz
    tar xzf ioncube_loaders_lin_x86-64.tar.gz
    cp ioncube/$IONCUBE_FILE "$PHP_EXT_DIR/"
    rm -rf /tmp/ioncube /tmp/ioncube_loaders_lin_x86-64.tar.gz
  fi
  
  # Konfigurasi loader
  echo "zend_extension=$IONCUBE_FILE" > /etc/php/7.2/apache2/conf.d/00-ioncube.ini
  echo "zend_extension=$IONCUBE_FILE" > /etc/php/7.2/cli/conf.d/00-ioncube.ini
  
  success "Ioncube Loader terinstall"
fi

# ==========================================
# STEP 5: KONFIGURASI PHP
# ==========================================
step "5/7" "Konfigurasi PHP"

PHP_INI="/etc/php/7.2/apache2/php.ini"

if [ -f "$PHP_INI" ]; then
  # Backup dulu
  cp "$PHP_INI" "${PHP_INI}.bak.$(date +%Y%m%d)"
  
  sed -i 's/^upload_max_filesize.*/upload_max_filesize = 100M/' "$PHP_INI"
  sed -i 's/^post_max_size.*/post_max_size = 100M/' "$PHP_INI"
  sed -i 's/^max_execution_time.*/max_execution_time = 120/' "$PHP_INI"
  sed -i 's/^max_input_time.*/max_input_time = 120/' "$PHP_INI"
  sed -i 's/^memory_limit.*/memory_limit = 256M/' "$PHP_INI"
  sed -i 's/^;*allow_url_fopen.*/allow_url_fopen = On/' "$PHP_INI"
  
  success "php.ini dikonfigurasi"
else
  warning "File php.ini tidak ditemukan di $PHP_INI"
fi

# ==========================================
# STEP 6: INSTALL & KONFIGURASI MySQL
# ==========================================
step "6/7" "Konfigurasi MySQL/MariaDB"

if ! dpkg -l | grep -q "mariadb-server\|mysql-server"; then
  info "Menginstall MariaDB Server..."
  apt-get install -y -qq mariadb-server mariadb-client > /dev/null 2>&1
  systemctl enable mariadb > /dev/null 2>&1
  systemctl start mariadb
  success "MariaDB terinstall"
else
  success "MySQL/MariaDB sudah terinstall (skip)"
fi

info "Membuat user db_manager..."

if [ -z "$MYSQL_ROOT_PASS" ]; then
  MYSQL_CMD="mysql -u root"
else
  MYSQL_CMD="mysql -u root -p$MYSQL_ROOT_PASS"
fi

$MYSQL_CMD -e "DROP USER IF EXISTS '${DB_MGR_USER}'@'localhost';" 2>/dev/null || true
$MYSQL_CMD -e "DROP USER IF EXISTS '${DB_MGR_USER}'@'%';" 2>/dev/null || true
$MYSQL_CMD -e "CREATE USER '${DB_MGR_USER}'@'localhost' IDENTIFIED BY '${DB_MGR_PASS}';" 2>/dev/null
$MYSQL_CMD -e "CREATE USER '${DB_MGR_USER}'@'%' IDENTIFIED BY '${DB_MGR_PASS}';" 2>/dev/null
$MYSQL_CMD -e "GRANT ALL PRIVILEGES ON *.* TO '${DB_MGR_USER}'@'localhost' WITH GRANT OPTION;" 2>/dev/null
$MYSQL_CMD -e "GRANT ALL PRIVILEGES ON *.* TO '${DB_MGR_USER}'@'%' WITH GRANT OPTION;" 2>/dev/null
$MYSQL_CMD -e "FLUSH PRIVILEGES;" 2>/dev/null

success "User '$DB_MGR_USER' berhasil dibuat"

# ==========================================
# STEP 7: DEPLOY APLIKASI GURUPEDIA
# ==========================================
step "7/7" "Deploy Aplikasi Gurupedia"

# Buat direktori
mkdir -p "$INSTALL_DIR"

# Cek apakah paket berisi folder gurupedia/ (installer bundle)
if [ -d "$APP_DIR" ]; then
  info "Menyalin dari paket installer..."
  cp -r "$APP_DIR"/* "$INSTALL_DIR/" 2>/dev/null || true
  cp -r "$APP_DIR"/.htaccess "$INSTALL_DIR/" 2>/dev/null || true
elif [ -f "$SCRIPT_DIR/admin.php" ]; then
  info "Menyalin dari direktori saat ini..."
  cp "$SCRIPT_DIR"/*.php "$INSTALL_DIR/" 2>/dev/null || true
  cp "$SCRIPT_DIR"/*.html "$INSTALL_DIR/" 2>/dev/null || true
  cp "$SCRIPT_DIR"/.htaccess "$INSTALL_DIR/" 2>/dev/null || true
  [ -f "$SCRIPT_DIR/sourcecode.zip" ] && cp "$SCRIPT_DIR/sourcecode.zip" "$INSTALL_DIR/"
else
  warning "File aplikasi tidak ditemukan di $APP_DIR atau $SCRIPT_DIR"
  warning "Silakan salin file aplikasi secara manual ke $INSTALL_DIR"
fi

# Update config.php dengan kredensial yang benar
if [ -f "$INSTALL_DIR/config.php" ]; then
  info "Mengupdate config.php..."
  
  # Detect MySQL host (Docker vs Local)
  DETECTED_HOST="localhost"
  if command -v docker &> /dev/null && docker ps 2>/dev/null | grep -qi mysql; then
    DETECTED_HOST="172.17.0.1"
    info "Docker MySQL terdeteksi, menggunakan host: $DETECTED_HOST"
  fi
  
  sed -i "s|define('DB_MGR_HOST',.*|define('DB_MGR_HOST', '${DETECTED_HOST}');|" "$INSTALL_DIR/config.php"
  sed -i "s|define('DB_MGR_USER',.*|define('DB_MGR_USER', '${DB_MGR_USER}');|" "$INSTALL_DIR/config.php"
  sed -i "s|define('DB_MGR_PASS',.*|define('DB_MGR_PASS', '${DB_MGR_PASS}');|" "$INSTALL_DIR/config.php"
  sed -i "s|define('APP_DOMAIN',.*|define('APP_DOMAIN', '${DOMAIN}');|" "$INSTALL_DIR/config.php"
  
  success "config.php diupdate"
fi

# Buat folder _template jika belum ada
mkdir -p "$INSTALL_DIR/_template"
mkdir -p "$INSTALL_DIR/_docs"

# Set permissions
chown -R www-data:www-data "$INSTALL_DIR"
chmod -R 755 "$INSTALL_DIR"
success "Permission diset ke www-data"

# ==========================================
# KONFIGURASI APACHE VIRTUAL HOST
# ==========================================
info "Membuat Virtual Host Apache..."

cat > /etc/apache2/sites-available/gurupedia.conf << VHOST
<VirtualHost *:80>
    ServerName ${DOMAIN}
    DocumentRoot ${INSTALL_DIR}
    
    <Directory ${INSTALL_DIR}>
        Options -Indexes +FollowSymLinks
        AllowOverride All
        Require all granted
    </Directory>
    
    ErrorLog \${APACHE_LOG_DIR}/gurupedia_error.log
    CustomLog \${APACHE_LOG_DIR}/gurupedia_access.log combined
</VirtualHost>
VHOST

a2ensite gurupedia.conf > /dev/null 2>&1
a2dissite 000-default.conf > /dev/null 2>&1 || true
success "Virtual Host dikonfigurasi"

# ==========================================
# RESTART SERVICES
# ==========================================
info "Merestart services..."
systemctl restart apache2
success "Apache2 di-restart"

# ==========================================
# VERIFIKASI INSTALASI
# ==========================================
echo ""
echo -e "${GREEN}╔══════════════════════════════════════════════╗${NC}"
echo -e "${GREEN}║                                              ║${NC}"
echo -e "${GREEN}║   ${BOLD}✅ INSTALASI BERHASIL!${NC}${GREEN}                     ║${NC}"
echo -e "${GREEN}║                                              ║${NC}"
echo -e "${GREEN}╚══════════════════════════════════════════════╝${NC}"
echo ""

echo -e "${BOLD}📋 RINGKASAN INSTALASI:${NC}"
echo "───────────────────────────────────"
echo -e "  Portal     : ${CYAN}http://${DOMAIN}/${NC}"
echo -e "  Admin      : ${CYAN}http://${DOMAIN}/admin.php${NC}"
echo -e "  Registrasi : ${CYAN}http://${DOMAIN}/register.html${NC}"
echo -e "  Install Dir: ${CYAN}${INSTALL_DIR}${NC}"
echo -e "  DB Manager : ${CYAN}${DB_MGR_USER}${NC}"
echo ""

echo -e "${BOLD}📌 LANGKAH SELANJUTNYA:${NC}"
echo "───────────────────────────────────"
echo "  1. Buka http://${DOMAIN}/admin.php"
echo "  2. Daftarkan akun admin (hanya 1x)"
echo "  3. Pastikan file sourcecode.zip ada di ${INSTALL_DIR}/"
echo "  4. Mulai tambahkan sekolah dari panel admin!"
echo ""

# Cek PHP modules
echo -e "${BOLD}🔍 VERIFIKASI:${NC}"
echo "───────────────────────────────────"
echo -n "  PHP Version  : "; php7.2 -v 2>/dev/null | head -n1 || echo "NOT FOUND ❌"
echo -n "  Ioncube      : "; php7.2 -m 2>/dev/null | grep -qi ionCube && echo "OK ✅" || echo "NOT FOUND ❌"
echo -n "  MySQL ext    : "; php7.2 -m 2>/dev/null | grep -qi mysqli && echo "OK ✅" || echo "NOT FOUND ❌"
echo -n "  Curl ext     : "; php7.2 -m 2>/dev/null | grep -qi curl && echo "OK ✅" || echo "NOT FOUND ❌"
echo -n "  Zip ext      : "; php7.2 -m 2>/dev/null | grep -qi zip && echo "OK ✅" || echo "NOT FOUND ❌"
echo -n "  Apache2      : "; systemctl is-active apache2 2>/dev/null | grep -q active && echo "RUNNING ✅" || echo "STOPPED ❌"
echo -n "  MySQL/MariaDB: "; (systemctl is-active mysql 2>/dev/null || systemctl is-active mariadb 2>/dev/null) | grep -q active && echo "RUNNING ✅" || echo "STOPPED ❌"
echo ""

echo -e "${YELLOW}💡 TIP: Untuk SSL/HTTPS, install certbot:${NC}"
echo "  sudo apt install certbot python3-certbot-apache"
echo "  sudo certbot --apache -d ${DOMAIN}"
echo ""
