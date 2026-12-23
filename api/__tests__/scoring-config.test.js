const config = require("../services/scoring/config");

describe("scoring config", () => {
  describe("weights", () => {
    test("all weights are positive integers", () => {
      for (const [key, value] of Object.entries(config.weights)) {
        expect(typeof value).toBe("number");
        expect(Number.isInteger(value)).toBe(true);
        expect(value).toBeGreaterThan(0);
      }
    });

    test("contains expected weight keys", () => {
      const expectedKeys = [
        "firstAppearanceCharacter",
        "firstAppearanceTeam",
        "firstAppearanceConcept",
        "issueOne",
        "keyCreatorTier1",
        "keyCreatorTier2",
        "keyCreatorTier3",
        "movieSpecConfirmed",
        "movieSpecRumored",
        "movieSpeculation",
        "deathIssue",
        "storyArcStart",
      ];

      for (const key of expectedKeys) {
        expect(config.weights).toHaveProperty(key);
      }
    });

    test("creator tiers are ordered descending", () => {
      expect(config.weights.keyCreatorTier1).toBeGreaterThan(
        config.weights.keyCreatorTier2
      );
      expect(config.weights.keyCreatorTier2).toBeGreaterThan(
        config.weights.keyCreatorTier3
      );
    });

    test("movie spec weights are ordered by confidence", () => {
      expect(config.weights.movieSpecConfirmed).toBeGreaterThan(
        config.weights.movieSpecRumored
      );
      expect(config.weights.movieSpecRumored).toBeGreaterThan(
        config.weights.movieSpeculation
      );
    });
  });

  describe("thresholds", () => {
    test("thresholds are ordered (low < medium < high)", () => {
      expect(config.thresholds.low).toBeLessThan(config.thresholds.medium);
      expect(config.thresholds.medium).toBeLessThan(config.thresholds.high);
    });

    test("all thresholds are positive integers", () => {
      for (const [, value] of Object.entries(config.thresholds)) {
        expect(typeof value).toBe("number");
        expect(Number.isInteger(value)).toBe(true);
        expect(value).toBeGreaterThan(0);
      }
    });
  });

  describe("valuableCreatorRoles", () => {
    test("is a Set", () => {
      expect(config.valuableCreatorRoles).toBeInstanceOf(Set);
    });

    test("contains expected roles", () => {
      const expectedRoles = [
        "writer",
        "artist",
        "penciler",
        "cover",
        "penciller",
        "painter",
      ];

      for (const role of expectedRoles) {
        expect(config.valuableCreatorRoles.has(role)).toBe(true);
      }
    });

    test("does not contain non-valuable roles", () => {
      expect(config.valuableCreatorRoles.has("letterer")).toBe(false);
      expect(config.valuableCreatorRoles.has("colorist")).toBe(false);
      expect(config.valuableCreatorRoles.has("editor")).toBe(false);
    });
  });
});
