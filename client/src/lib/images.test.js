import { describe, expect, it } from "vitest";
import { coverProps } from "./images";

const CV = {
  small_url: "https://comicvine.gamespot.com/a/uploads/scale_small/1/x.jpg",
  medium_url: "https://comicvine.gamespot.com/a/uploads/scale_medium/1/x.jpg",
  super_url: "https://comicvine.gamespot.com/a/uploads/scale_large/1/x.jpg",
};

describe("coverProps", () => {
  it("gives cards the small image with the medium one for 2x screens", () => {
    expect(coverProps(CV, "card")).toEqual({
      src: CV.small_url,
      srcSet: `${CV.small_url} 1x, ${CV.medium_url} 2x`,
    });
  });

  it("gives the detail view the medium image with the large one for 2x screens", () => {
    expect(coverProps(CV, "detail")).toEqual({
      src: CV.medium_url,
      srcSet: `${CV.medium_url} 1x, ${CV.super_url} 2x`,
    });
  });

  it("falls back to whatever size exists and drops the srcSet", () => {
    expect(coverProps({ medium_url: CV.medium_url }, "card")).toEqual({ src: CV.medium_url });
    expect(coverProps({ small_url: CV.small_url }, "detail")).toEqual({ src: CV.small_url });
  });

  it("upgrades http links and handles a missing image", () => {
    expect(coverProps({ small_url: "http://i.annihil.us/x/portrait_uncanny.jpg" }, "card")).toEqual({
      src: "https://i.annihil.us/x/portrait_uncanny.jpg",
    });
    expect(coverProps(null, "card")).toBeNull();
    expect(coverProps({}, "detail")).toBeNull();
  });
});
