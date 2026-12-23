const request = require("supertest");
const express = require("express");

process.env.JWT_SECRET = "test-secret-for-auth-tests";

const { hashPassword, generateToken } = require("../services/auth");

jest.mock("../services/db", () => {
  const users = new Map();
  return {
    user: {
      findUnique: jest.fn(async ({ where }) => {
        if (where.email) return users.get(where.email) || null;
        if (where.id) {
          for (const u of users.values()) {
            if (u.id === where.id) return u;
          }
        }
        return null;
      }),
      create: jest.fn(async ({ data }) => {
        const user = {
          id: `user_${Date.now()}_${Math.random().toString(36).slice(2)}`,
          email: data.email,
          passwordHash: data.passwordHash,
          displayName: data.displayName,
          createdAt: new Date(),
          updatedAt: new Date(),
        };
        users.set(user.email, user);
        return user;
      }),
    },
    _users: users,
    _reset: () => users.clear(),
  };
});

const prisma = require("../services/db");
const authRoutes = require("../routes/auth");

function createApp() {
  const app = express();
  app.use(express.json());
  app.use("/", authRoutes());
  return app;
}

describe("Auth routes", () => {
  let app;

  beforeAll(() => {
    app = createApp();
  });

  beforeEach(() => {
    prisma._reset();
    jest.clearAllMocks();
  });

  describe("POST /api/auth/register", () => {
    test("registers with valid data → 201 + token", async () => {
      const res = await request(app).post("/api/auth/register").send({
        email: "test@example.com",
        password: "securepass123",
        displayName: "Test User",
      });

      expect(res.status).toBe(201);
      expect(res.body).toHaveProperty("token");
      expect(typeof res.body.token).toBe("string");
      expect(res.body.user).toMatchObject({
        email: "test@example.com",
        displayName: "Test User",
      });
      expect(res.body.user).toHaveProperty("id");
    });

    test("rejects missing fields → 400", async () => {
      const res = await request(app)
        .post("/api/auth/register")
        .send({ email: "test@example.com" });

      expect(res.status).toBe(400);
      expect(res.body).toHaveProperty("error");
    });

    test("rejects duplicate email → 409", async () => {
      await request(app).post("/api/auth/register").send({
        email: "dupe@example.com",
        password: "pass123",
        displayName: "First User",
      });

      const res = await request(app).post("/api/auth/register").send({
        email: "dupe@example.com",
        password: "pass456",
        displayName: "Second User",
      });

      expect(res.status).toBe(409);
      expect(res.body.error).toMatch(/already exists/i);
    });
  });

  describe("POST /api/auth/login", () => {
    beforeEach(async () => {
      const passwordHash = await hashPassword("correctpassword");
      prisma._users.set("login@example.com", {
        id: "user_login_1",
        email: "login@example.com",
        passwordHash,
        displayName: "Login User",
        createdAt: new Date(),
        updatedAt: new Date(),
      });
    });

    test("logs in with valid credentials → 200 + token", async () => {
      const res = await request(app).post("/api/auth/login").send({
        email: "login@example.com",
        password: "correctpassword",
      });

      expect(res.status).toBe(200);
      expect(res.body).toHaveProperty("token");
      expect(typeof res.body.token).toBe("string");
      expect(res.body.user).toMatchObject({
        id: "user_login_1",
        email: "login@example.com",
        displayName: "Login User",
      });
    });

    test("rejects wrong password → 401", async () => {
      const res = await request(app).post("/api/auth/login").send({
        email: "login@example.com",
        password: "wrongpassword",
      });

      expect(res.status).toBe(401);
      expect(res.body.error).toMatch(/invalid/i);
    });

    test("rejects non-existent user → 401", async () => {
      const res = await request(app).post("/api/auth/login").send({
        email: "nobody@example.com",
        password: "anypassword",
      });

      expect(res.status).toBe(401);
      expect(res.body.error).toMatch(/invalid/i);
    });

    test("rejects missing fields → 400", async () => {
      const res = await request(app)
        .post("/api/auth/login")
        .send({ email: "login@example.com" });

      expect(res.status).toBe(400);
      expect(res.body).toHaveProperty("error");
    });
  });

  describe("GET /api/auth/me", () => {
    test("returns user data with valid token", async () => {
      const passwordHash = await hashPassword("mypassword");
      prisma._users.set("me@example.com", {
        id: "user_me_1",
        email: "me@example.com",
        passwordHash,
        displayName: "Me User",
        createdAt: new Date(),
        updatedAt: new Date(),
      });

      const token = generateToken("user_me_1");

      const res = await request(app)
        .get("/api/auth/me")
        .set("Authorization", `Bearer ${token}`);

      expect(res.status).toBe(200);
      expect(res.body.user).toMatchObject({
        id: "user_me_1",
        email: "me@example.com",
        displayName: "Me User",
      });
    });

    test("rejects request without token → 401", async () => {
      const res = await request(app).get("/api/auth/me");

      expect(res.status).toBe(401);
      expect(res.body.error).toMatch(/authentication/i);
    });

    test("rejects invalid token → 401", async () => {
      const res = await request(app)
        .get("/api/auth/me")
        .set("Authorization", "Bearer invalid-token-here");

      expect(res.status).toBe(401);
      expect(res.body.error).toMatch(/invalid|expired/i);
    });
  });
});
