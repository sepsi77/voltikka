# Voltikka Laravel Application - Production
FROM dunglas/frankenphp:1-php8.4

# Kamal (VPS, config/deploy.yml) refuses an image without this label; Railway ignores it.
LABEL service="voltikka"

# Install system dependencies and PHP extensions
# Note: libjpeg62-turbo-dev for JPEG, libwebp-dev for WebP support in GD
RUN apt-get update && apt-get install -y \
    git \
    curl \
    libpng-dev \
    libjpeg62-turbo-dev \
    libicu-dev \
    libonig-dev \
    libxml2-dev \
    libpq-dev \
    libwebp-dev \
    libzip-dev \
    zip \
    unzip \
    supervisor \
    nodejs \
    npm \
    default-mysql-client \
    sqlite3 \
    $PHPIZE_DEPS \
    && docker-php-ext-configure gd --with-jpeg --with-webp \
    && docker-php-ext-install pdo pdo_pgsql pdo_mysql mbstring exif pcntl bcmath gd zip intl \
    && pecl install excimer redis \
    && docker-php-ext-enable excimer redis \
    && apt-get clean && rm -rf /var/lib/apt/lists/*

# Contract list warming must happen at container start (not image build),
# because it requires a live database connection.
ENV WARM_CONTRACT_CACHE_ON_START=1

# Install Composer
COPY --from=composer:latest /usr/bin/composer /usr/bin/composer

# Set working directory
WORKDIR /app

# Copy application files
COPY laravel/ .

# Install PHP dependencies
RUN composer install --no-dev --optimize-autoloader

# Install Node.js dependencies and build assets
RUN npm ci && npm run build && rm -rf node_modules

# Temporal worker (tasks/temporal-orchestration/, service voltikka-worker). uv installs the pinned
# Python and the locked dependencies of orchestration/uv.lock; the web service never starts it.
COPY --from=ghcr.io/astral-sh/uv:0.13.6 /uv /usr/local/bin/uv
ENV UV_PYTHON_INSTALL_DIR=/opt/python \
    UV_PROJECT_ENVIRONMENT=/opt/orchestration/.venv \
    UV_COMPILE_BYTECODE=1 \
    UV_LINK_MODE=copy
# The own S model package (forecast/) is a path dependency of the worker (../forecast in uv.lock).
COPY forecast/pyproject.toml /opt/forecast/
COPY forecast/src /opt/forecast/src
# The journalist database (VOL-51) is a path dependency of the worker (../press-db in uv.lock); its
# YAML config is read at run time. Its SQLite file lives on the storage volume, where the web role's
# Filament admin reads it (Laravel connection `press`). sqlite3 is the CLI that spatie/laravel-backup
# uses to dump it in the nightly backup.
COPY press-db/pyproject.toml /opt/press-db/
COPY press-db/src /opt/press-db/src
COPY press-db/config /opt/press-db/config
ENV PRESS_DB_SETTINGS=/opt/press-db/config/settings.yaml \
    PRESS_DB_DATABASE=/app/storage/app/press-db/press.db
COPY orchestration/pyproject.toml orchestration/uv.lock /opt/orchestration/
COPY orchestration/src /opt/orchestration/src
RUN cd /opt/orchestration && uv sync --frozen --no-dev --python 3.13 && rm -rf /root/.cache/uv
# The model activities run `python -m $S_MODEL_MODULE`; the image always contains the package.
ENV S_MODEL_MODULE=voltikka_forecast.s
COPY docker-worker-entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/docker-worker-entrypoint.sh

# Create storage directories and set permissions
RUN mkdir -p storage/logs storage/framework/{cache,sessions,views} bootstrap/cache \
    && chmod -R 775 storage bootstrap/cache \
    && chown -R www-data:www-data storage bootstrap/cache

# Compiled Blade views belong to one container. During a deploy the old and the new web share the
# storage volume, and a compiled view of one version can call classes that the other does not have.
ENV VIEW_COMPILED_PATH=/app/bootstrap/cache/views

# PHP settings: upload limits, no arguments in stack traces (the image has no php.ini)
COPY php-uploads.ini /usr/local/etc/php/conf.d/voltikka-uploads.ini

# Copy supervisor configuration
COPY supervisord.conf /etc/supervisor/conf.d/supervisord.conf

# Copy and prepare entrypoint script
COPY docker-entrypoint.sh /usr/local/bin/
RUN chmod +x /usr/local/bin/docker-entrypoint.sh

# Expose port
EXPOSE 8000

# Health check
HEALTHCHECK --interval=30s --timeout=3s --start-period=5s --retries=3 \
    CMD curl -f http://localhost:8000/up || exit 1

# Sentry release of the PHP and Python events: the full source commit, from
# scripts/build-and-push-image.sh. It changes with every build, so it stays below the cached layers.
ARG SOURCE_COMMIT=""
ENV SENTRY_RELEASE=$SOURCE_COMMIT

# Run entrypoint (handles storage setup, migrations, then starts supervisor)
ENTRYPOINT ["/usr/local/bin/docker-entrypoint.sh"]
