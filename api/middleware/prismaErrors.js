function handlePrismaError(err, res, context) {
  // Prisma known request errors have a `code` property like P2002, P2025
  if (err.code === "P2002") {
    const fields = err.meta?.target;
    return res.status(409).json({
      error: fields
        ? `A record with this ${Array.isArray(fields) ? fields.join(", ") : fields} already exists`
        : `Duplicate record in ${context}`,
    });
  }

  if (err.code === "P2025") {
    return res.status(404).json({ error: "Record not found" });
  }

  // Connection errors
  if (
    err.constructor?.name === "PrismaClientInitializationError" ||
    err.constructor?.name === "PrismaClientRustPanicError" ||
    (err.message && err.message.includes("Can't reach database server"))
  ) {
    console.error(`Database connection error in ${context}:`, err.message);
    return res.status(503).json({ error: "Database temporarily unavailable" });
  }

  return null;
}

module.exports = { handlePrismaError };
