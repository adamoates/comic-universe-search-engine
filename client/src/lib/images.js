// Cover images come in several sizes (Comic Vine: small ~400px, medium
// ~600px, super ~800px wide). Each slot gets the size that fills it, plus
// the next size up for high-density screens, so covers stay sharp.
const SIZES = {
  card: ["small_url", "medium_url"],
  detail: ["medium_url", "super_url"],
};

const https = (url) => url.replace(/^http:\/\//, "https://");

export function coverProps(image, slot) {
  if (!image) return null;
  const [base, hiDpi] = SIZES[slot];
  const fallback = ["medium_url", "small_url", "super_url"];
  const src = image[base] || fallback.map((k) => image[k]).find(Boolean);
  if (!src) return null;

  const props = { src: https(src) };
  if (image[base] && image[hiDpi]) {
    props.srcSet = `${https(image[base])} 1x, ${https(image[hiDpi])} 2x`;
  }
  return props;
}
