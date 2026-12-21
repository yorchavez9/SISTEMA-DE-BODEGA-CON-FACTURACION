import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

const badgeVariants = cva(
  "inline-flex items-center justify-center rounded-md px-2 py-0.5 text-xs font-medium w-fit whitespace-nowrap shrink-0 [&>svg]:size-3 gap-1 [&>svg]:pointer-events-none focus-visible:foco transition-colors overflow-hidden",
  {
    variants: {
      variant: {
        default:
          "bg-primary/12 text-primary-texto [a&]:hover:bg-primary/20",
        secondary:
          "bg-muted text-muted-foreground [a&]:hover:bg-accent",
        destructive:
          "bg-destructive/12 text-destructive-foreground [a&]:hover:bg-destructive/20",
        aviso: "bg-aviso/15 text-aviso-foreground",
        outline:
          "bg-muted text-foreground [a&]:hover:bg-accent",
      },
    },
    defaultVariants: {
      variant: "default",
    },
  }
)

function Badge({
  className,
  variant,
  asChild = false,
  ...props
}: React.ComponentProps<"span"> &
  VariantProps<typeof badgeVariants> & { asChild?: boolean }) {
  const Comp = asChild ? Slot : "span"

  return (
    <Comp
      data-slot="badge"
      className={cn(badgeVariants({ variant }), className)}
      {...props}
    />
  )
}

export { Badge, badgeVariants }
