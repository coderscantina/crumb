# The crumb scanner worker. Build from this directory:
#   docker build -t crumb-scanner packages/scanner
#   docker run --rm -e CRUMB_URL -e CRUMB_SCANNER_TOKEN -e CRUMB_SCANNER_SECRET crumb-scanner [--once]
FROM oven/bun:1.4.5-slim

ENV PLAYWRIGHT_BROWSERS_PATH=/ms-playwright
WORKDIR /app

COPY package.json ./
RUN bun install --production \
    && bunx playwright install --with-deps chromium-headless-shell \
    && rm -rf /var/lib/apt/lists/* /root/.bun/install/cache

COPY src ./src

USER bun
ENTRYPOINT ["bun", "src/cli.ts"]
