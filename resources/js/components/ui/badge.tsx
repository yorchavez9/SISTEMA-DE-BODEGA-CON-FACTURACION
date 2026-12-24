import { Slot } from "@radix-ui/react-slot"
import { cva, type VariantProps } from "class-variance-authority"
import * as React from "react"

import { cn } from "@/lib/utils"

/*
 * Estados del sistema: una pastilla tenue con un punto del color que dice qué
 * significa. El color nunca va solo: siempre acompaña al texto.
 *   default / exito: listo, pagado, aceptado
 *   outline / info: en curso, pendiente
 *   aviso: requiere atención
 *   destructive: problema
 *   secondary / neutro: inactivo, sin efecto
 */
const badgeVariants = cva(
  "inline-flex items-center justify-center gap-1.5 rounded-full px-2 py-0.5 text-xs font-medium leading-5 w-fit whitespace-nowrap shrink-0 [&>svg]:size-3 [&>svg]:pointer-events-none focus-visible:foco transition-colors overflow-hidden before:size-1.5 before:shrink-0 before:rounded-full before:content-['']",
  {
    variants: {
      variant: {
        default: "bg-exito/12 text-exito-foreground before:bg-exito",
        exito: "bg-exito/12 text-exito-foreground before:bg-exito",
        outline: "bg-info/12 text-info-foreground before:bg-info",
        info: "bg-info/12 text-info-foreground before:bg-info",
        aviso: "bg-aviso/18 text-aviso-foreground before:bg-aviso",
        destructive:
          "bg-destructive/12 text-destructive-foreground before:bg-destructive",
        secondary:
          "bg-foreground/6 text-muted-foreground before:bg-muted-foreground/50",
        neutro:
          "bg-foreground/6 text-muted-foreground before:bg-muted-foreground/50",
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
