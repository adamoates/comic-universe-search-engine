const { scoreIssue } = require("../services/scoring/engine");
const config = require("../services/scoring/config");

function makeIssueData(overrides = {}) {
  return {
    issue_number: "5",
    first_appearance_characters: [],
    first_appearance_teams: [],
    first_appearance_concepts: [],
    person_credits: [],
    character_credits: [],
    character_died_in: [],
    story_arc_credits: [],
    ...overrides,
  };
}

function makeContext(overrides = {}) {
  return {
    hotCreators: [],
    watchlistEntries: [],
    ...overrides,
  };
}

describe("scoreIssue", () => {
  test("scores first appearance characters correctly", async () => {
    const issueData = makeIssueData({
      first_appearance_characters: [{ name: "New Hero" }],
    });

    const result = await scoreIssue(issueData, makeContext());

    expect(result.totalScore).toBeGreaterThanOrEqual(50);
    expect(result.flags.hasFirstAppearance).toBe(true);
    expect(result.signals.firstAppearanceCharacters).toContain("New Hero");
    expect(result.breakdown.firstAppearance).toBe(
      config.weights.firstAppearanceCharacter
    );
  });

  test("scores first appearance teams correctly", async () => {
    const issueData = makeIssueData({
      first_appearance_teams: [{ name: "New Team" }],
    });

    const result = await scoreIssue(issueData, makeContext());

    expect(result.flags.hasFirstAppearance).toBe(true);
    expect(result.signals.firstAppearanceTeams).toContain("New Team");
    expect(result.breakdown.firstAppearance).toBe(
      config.weights.firstAppearanceTeam
    );
  });

  test("scores issue #1 correctly", async () => {
    const issueData = makeIssueData({ issue_number: "1" });

    const result = await scoreIssue(issueData, makeContext());

    expect(result.totalScore).toBe(config.weights.issueOne);
    expect(result.breakdown.issueOne).toBe(config.weights.issueOne);
    expect(result.flags.isIssueOne).toBe(true);
  });

  test("does not score issue_number other than '1' as issueOne", async () => {
    const issueData = makeIssueData({ issue_number: "2" });

    const result = await scoreIssue(issueData, makeContext());

    expect(result.breakdown.issueOne).toBe(0);
    expect(result.flags.isIssueOne).toBe(false);
  });

  test("matches key creators by name (case-insensitive)", async () => {
    const issueData = makeIssueData({
      person_credits: [{ name: "peach momoko", role: "cover" }],
    });
    const context = makeContext({
      hotCreators: [{ name: "Peach Momoko", tier: 1 }],
    });

    const result = await scoreIssue(issueData, context);

    expect(result.flags.hasKeyCreator).toBe(true);
    expect(result.signals.keyCreators).toEqual(
      expect.arrayContaining([
        expect.objectContaining({ name: "Peach Momoko", tier: 1 }),
      ])
    );
    expect(result.breakdown.keyCreator).toBe(config.weights.keyCreatorTier1);
  });

  test("ignores creators in non-valuable roles", async () => {
    const issueData = makeIssueData({
      person_credits: [{ name: "Peach Momoko", role: "letterer" }],
    });
    const context = makeContext({
      hotCreators: [{ name: "Peach Momoko", tier: 1 }],
    });

    const result = await scoreIssue(issueData, context);

    expect(result.flags.hasKeyCreator).toBe(false);
    expect(result.signals.keyCreators).toHaveLength(0);
    expect(result.breakdown.keyCreator).toBe(0);
  });

  test("matches movie speculation against watchlist by name", async () => {
    const issueData = makeIssueData({
      character_credits: [{ name: "Doctor Doom", id: 1234 }],
    });
    const context = makeContext({
      watchlistEntries: [
        {
          name: "Doctor Doom",
          comicVineId: 1234,
          confidence: "confirmed",
          production: "Avengers: Doomsday",
        },
      ],
    });

    const result = await scoreIssue(issueData, context);

    expect(result.flags.hasMovieSpec).toBe(true);
    expect(result.signals.movieSpecMatches).toEqual(
      expect.arrayContaining([
        expect.objectContaining({
          character: "Doctor Doom",
          production: "Avengers: Doomsday",
          confidence: "confirmed",
        }),
      ])
    );
    expect(result.breakdown.movieSpec).toBe(config.weights.movieSpecConfirmed);
  });

  test("scores rumored movie speculation at lower weight", async () => {
    const issueData = makeIssueData({
      character_credits: [{ name: "Silver Surfer" }],
    });
    const context = makeContext({
      watchlistEntries: [
        {
          name: "Silver Surfer",
          confidence: "rumored",
          production: "Fantastic Four 2",
        },
      ],
    });

    const result = await scoreIssue(issueData, context);

    expect(result.breakdown.movieSpec).toBe(config.weights.movieSpecRumored);
  });

  test("scores death issues", async () => {
    const issueData = makeIssueData({
      character_died_in: [{ name: "Uncle Ben" }, { name: "Gwen Stacy" }],
    });

    const result = await scoreIssue(issueData, makeContext());

    expect(result.flags.hasDeathIssue).toBe(true);
    expect(result.signals.deaths).toContain("Uncle Ben");
    expect(result.signals.deaths).toContain("Gwen Stacy");
    expect(result.breakdown.death).toBe(config.weights.deathIssue * 2);
  });

  test("scores story arcs", async () => {
    const issueData = makeIssueData({
      story_arc_credits: [{ name: "Secret Wars" }],
    });

    const result = await scoreIssue(issueData, makeContext());

    expect(result.flags.hasStoryArcSignificance).toBe(true);
    expect(result.signals.storyArcs).toContain("Secret Wars");
    expect(result.breakdown.storyArc).toBe(config.weights.storyArcStart);
  });

  test("handles empty/null fields gracefully", async () => {
    const issueData = {
      issue_number: null,
      first_appearance_characters: undefined,
      first_appearance_teams: null,
      first_appearance_concepts: [],
      person_credits: undefined,
      character_credits: null,
      character_died_in: [],
      story_arc_credits: undefined,
    };

    const result = await scoreIssue(issueData, makeContext());

    expect(result.totalScore).toBe(0);
    expect(result.flags.hasFirstAppearance).toBe(false);
    expect(result.flags.isIssueOne).toBe(false);
    expect(result.flags.hasKeyCreator).toBe(false);
    expect(result.flags.hasMovieSpec).toBe(false);
    expect(result.flags.hasDeathIssue).toBe(false);
    expect(result.flags.hasStoryArcSignificance).toBe(false);
  });

  test("handles completely empty object", async () => {
    const result = await scoreIssue({}, makeContext());

    expect(result.totalScore).toBe(0);
    expect(result.flags.hasFirstAppearance).toBe(false);
    expect(result.flags.isIssueOne).toBe(false);
  });

  test("combines multiple signals correctly", async () => {
    const issueData = makeIssueData({
      first_appearance_characters: [{ name: "New Hero" }],
      person_credits: [{ name: "Todd McFarlane", role: "artist" }],
      character_credits: [{ name: "Doctor Doom", id: 100 }],
    });
    const context = makeContext({
      hotCreators: [{ name: "Todd McFarlane", tier: 2 }],
      watchlistEntries: [
        {
          name: "Doctor Doom",
          comicVineId: 100,
          confidence: "confirmed",
          production: "Avengers: Doomsday",
        },
      ],
    });

    const result = await scoreIssue(issueData, context);

    const expectedScore =
      config.weights.firstAppearanceCharacter +
      config.weights.keyCreatorTier2 +
      config.weights.movieSpecConfirmed;

    expect(result.totalScore).toBe(expectedScore);
    expect(result.flags.hasFirstAppearance).toBe(true);
    expect(result.flags.hasKeyCreator).toBe(true);
    expect(result.flags.hasMovieSpec).toBe(true);
  });
});
