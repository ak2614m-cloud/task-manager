FROM node:22-alpine
WORKDIR /app

# Only production packages (no PGlite, that's just for tests)
COPY package.json package-lock.json ./
RUN npm ci --omit=dev

COPY index.js auth.js tasks.js ./

EXPOSE 4000
CMD ["node", "index.js"]
