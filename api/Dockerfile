FROM node:22-alpine AS deps
WORKDIR /api
COPY package*.json .
RUN npm ci --omit=dev

FROM node:22-alpine
WORKDIR /api
COPY --from=deps /api/node_modules ./node_modules
COPY . .
RUN npx prisma generate
EXPOSE 4000
CMD ["sh", "-c", "npx prisma migrate deploy && node app.js"]
