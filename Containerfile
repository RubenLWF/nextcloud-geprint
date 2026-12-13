# SPDX-FileCopyrightText: 2026 GEWIS
# SPDX-License-Identifier: AGPL-3.0-or-later

FROM node:24-alpine AS build
WORKDIR /src
COPY package.json package-lock.json ./
RUN npm ci
COPY vite.config.js ./
COPY appinfo ./appinfo
COPY src ./src
RUN npm run build
# Set by the release workflow; Nextcloud only runs an app upgrade when this version changes.
ARG VERSION
RUN if [ -n "$VERSION" ]; then \
      echo "$VERSION" | grep -Eqx '[0-9]+\.[0-9]+\.[0-9]+' \
        && sed -i "s|<version>[^<]*</version>|<version>$VERSION</version>|" appinfo/info.xml \
        && grep -q "<version>$VERSION</version>" appinfo/info.xml; \
    fi

# Only carries the app; an init container copies /app/geprint into Nextcloud's custom_apps.
FROM busybox:stable
COPY --chown=33:33 --from=build /src/appinfo /app/geprint/appinfo
COPY --chown=33:33 lib /app/geprint/lib
COPY --chown=33:33 LICENSE /app/geprint/LICENSE
COPY --chown=33:33 --from=build /src/js /app/geprint/js
COPY --chown=33:33 --from=build /src/css /app/geprint/css
